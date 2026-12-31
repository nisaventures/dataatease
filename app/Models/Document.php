<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A stored file. Always on the private disk (never under public_html) and
 * only downloaded through authorised routes.
 */
class Document extends Model
{
    use Auditable, SoftDeletes;

    public const CATEGORIES = [
        'applicant_id' => 'Photo ID',
        'supporting' => 'Supporting document',
        'signed_release' => 'Signed authorization (release)',
        'signature' => 'Hand-drawn signature',
        'report_upload' => 'Uploaded report',
        'report_version' => 'Earlier report version',
        'report_source' => 'Edited report text',
        'internal' => 'Internal',
        'requested_document' => 'Requested from the candidate',
        'shared_by_staff' => 'Shared by Data At Ease',
        'staff_internal' => 'Internal (Data At Ease only)',
        'client_upload' => 'Uploaded by the client',
        'chat_attachment' => 'Team Chat attachment',
        'invoice_pdf' => 'Invoice (PDF)',
    ];

    /** Files for Data At Ease only: never listed or downloadable in the Client Portal. */
    public const HIDDEN_FROM_CLIENTS = ['report_version', 'report_source', 'requested_document', 'staff_internal'];

    protected $fillable = ['owner_type', 'owner_id', 'category', 'client_visible', 'disk', 'path', 'original_name', 'mime', 'size', 'sha256', 'uploaded_by_type', 'uploaded_by_id'];

    protected static function booted(): void
    {
        static::creating(fn (Document $d) => $d->uuid ??= (string) Str::uuid());
    }

    protected function casts(): array
    {
        return ['client_visible' => 'boolean'];
    }

    /** Whether the Client Portal lists this file: the staff's Yes/No choice, else the default for its type. */
    public function visibleToClient(): bool
    {
        return $this->client_visible ?? ! in_array($this->category, self::HIDDEN_FROM_CLIENTS, true);
    }

    /** Only files the client may see (same rule as visibleToClient()). */
    public function scopeVisibleToClients(Builder $query): void
    {
        $query->where(fn ($q) => $q->where('client_visible', true)
            ->orWhere(fn ($q) => $q->whereNull('client_visible')->whereNotIn('category', self::HIDDEN_FROM_CLIENTS)));
    }

    public static function store(Model $owner, UploadedFile $file, string $category, ?Model $uploadedBy = null): self
    {
        $folder = $owner->getMorphClass().'/'.($owner->uuid ?? $owner->getKey());
        $path = $file->storeAs($folder, Str::random(40).'.'.strtolower($file->extension() ?: 'bin'), 'local');

        return static::create([
            'owner_type' => $owner->getMorphClass(),
            'owner_id' => $owner->getKey(),
            'category' => $category,
            'disk' => 'local',
            'path' => $path,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'mime' => $file->getMimeType() ?? 'application/octet-stream',
            'size' => $file->getSize(),
            'sha256' => hash_file('sha256', $file->getRealPath()),
            'uploaded_by_type' => $uploadedBy?->getMorphClass(),
            'uploaded_by_id' => $uploadedBy?->getKey(),
        ]);
    }

    /** Stores a file the system generated (for example a signed PDF). */
    public static function storeContents(Model $owner, string $contents, string $name, string $mime, string $category, ?Model $createdBy = null): self
    {
        $folder = $owner->getMorphClass().'/'.($owner->uuid ?? $owner->getKey());
        $path = $folder.'/'.Str::random(40).'.'.strtolower(pathinfo($name, PATHINFO_EXTENSION) ?: 'bin');
        Storage::disk('local')->put($path, $contents);

        return static::create([
            'owner_type' => $owner->getMorphClass(),
            'owner_id' => $owner->getKey(),
            'category' => $category,
            'disk' => 'local',
            'path' => $path,
            'original_name' => mb_substr($name, 0, 255),
            'mime' => $mime,
            'size' => strlen($contents),
            'sha256' => hash('sha256', $contents),
            'uploaded_by_type' => $createdBy?->getMorphClass(),
            'uploaded_by_id' => $createdBy?->getKey(),
        ]);
    }

    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    public function uploadedBy(): MorphTo
    {
        return $this->morphTo();
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? $this->category;
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }

    public function readableSize(): string
    {
        return $this->size >= 1048576 ? round($this->size / 1048576, 1).' MB' : max(1, round($this->size / 1024)).' KB';
    }

    /**
     * Whether the stored file is really on the server. A record can outlive its file
     * (for example when an update replaced the storage folder); log that once per request.
     */
    public function fileExists(): bool
    {
        $exists = $this->path && Storage::disk($this->disk)->exists($this->path);
        if (! $exists) {
            Log::warning('Stored file is missing on the server', ['document' => $this->uuid, 'category' => $this->category, 'path' => $this->path]);
        }

        return $exists;
    }

    /** Stop with "file not found" (404) instead of a server error when the stored file is missing. */
    public function abortIfMissing(): void
    {
        abort_unless($this->fileExists(), 404, 'This file could not be found on the server. Please contact Data At Ease.');
    }

    public function contents(): ?string
    {
        return Storage::disk($this->disk)->get($this->path);
    }

    public function auditCompanyId(): ?int
    {
        return $this->owner?->company_id ?? null;
    }
}
