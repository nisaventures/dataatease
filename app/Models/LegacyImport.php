<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One data-migration run (test run or real import) with its reconciliation report. */
class LegacyImport extends Model
{
    protected $fillable = ['mode', 'status', 'started_by', 'options', 'counts', 'problems', 'spot_checks', 'error', 'started_at', 'finished_at', 'rolled_back_at'];

    protected function casts(): array
    {
        return [
            'options' => 'array', 'counts' => 'array', 'problems' => 'array', 'spot_checks' => 'array',
            'started_at' => 'datetime', 'finished_at' => 'datetime', 'rolled_back_at' => 'datetime',
        ];
    }

    public function startedBy(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'started_by')->withTrashed();
    }

    public function mappings(): HasMany
    {
        return $this->hasMany(LegacyImportMap::class);
    }

    public function isDryRun(): bool
    {
        return $this->mode === 'dry_run';
    }

    public function label(): string
    {
        return ($this->isDryRun() ? 'Test run' : 'Import').' #'.$this->id;
    }

    public function totalProblems(): int
    {
        return (int) collect($this->counts ?? [])->sum('problems');
    }
}
