<?php

namespace App\Support;

use App\Models\Applicant;
use App\Models\AuditLog;
use App\Models\ClientUser;
use App\Models\StaffUser;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Request;

/**
 * Central entry point for writing the audit history.
 *
 *   Audit::withReason('Applicant called to correct DOB', fn () => $applicant->update([...]));
 *   Audit::event('report_downloaded', $search, ['file' => 'x.pdf']);
 */
class Audit
{
    protected static ?string $reason = null;

    protected static bool $enabled = true;

    /** Actor for requests without a signed-in user (the applicant on their form link). */
    protected static ?Model $defaultActor = null;

    public static function setDefaultActor(?Model $actor): void
    {
        static::$defaultActor = $actor;
    }

    /** Run a callback with a reason attached to every audit entry it produces. */
    public static function withReason(?string $reason, Closure $callback): mixed
    {
        $previous = static::$reason;
        static::$reason = $reason;

        try {
            return $callback();
        } finally {
            static::$reason = $previous;
        }
    }

    /** Run a callback without auditing (system maintenance, seeding). */
    public static function withoutAuditing(Closure $callback): mixed
    {
        $previous = static::$enabled;
        static::$enabled = false;

        try {
            return $callback();
        } finally {
            static::$enabled = $previous;
        }
    }

    public static function record(string $event, ?Model $model, array $old = [], array $new = [], ?string $reason = null, ?Model $actor = null): ?AuditLog
    {
        if (! static::$enabled) {
            return null;
        }

        [$actorType, $actorId, $actorName] = static::resolveActor($actor);

        return AuditLog::create([
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'actor_name' => $actorName,
            'event' => $event,
            'auditable_type' => $model?->getMorphClass(),
            'auditable_id' => $model?->getKey(),
            'company_id' => $model && method_exists($model, 'auditCompanyId') ? $model->auditCompanyId() : null,
            ...static::context($model),
            'old_values' => $old ?: null,
            'new_values' => $new ?: null,
            'reason' => $reason ?? static::$reason,
            'ip_address' => Request::ip(),
            'user_agent' => substr((string) Request::userAgent(), 0, 255) ?: null,
            'url' => substr((string) Request::fullUrl(), 0, 255) ?: null,
        ]);
    }

    /** Record a non-model event (login, download, status change, ...). */
    public static function event(string $event, ?Model $subject = null, array $data = [], ?string $reason = null, ?Model $actor = null): ?AuditLog
    {
        return static::record($event, $subject, [], $data, $reason, $actor);
    }

    /**
     * The case a record belongs to (order, search, search type, applicant), so
     * the Activity Explorer can filter by them.
     *
     * @return array{order_id: ?int, order_search_id: ?int, product_id: ?int, applicant_id: ?int}
     */
    public static function context(?Model $model): array
    {
        $ctx = ['order_id' => null, 'order_search_id' => null, 'product_id' => null, 'applicant_id' => null];
        if (! $model) {
            return $ctx;
        }

        $a = $model->getAttributes();
        $key = $model->getKey();
        match ($model->getMorphClass()) {
            'order' => [$ctx['order_id'], $ctx['applicant_id']] = [$key, $a['applicant_id'] ?? null],
            'order_search' => [$ctx['order_search_id'], $ctx['order_id'], $ctx['product_id']] = [$key, $a['order_id'] ?? null, $a['product_id'] ?? null],
            'applicant' => $ctx['applicant_id'] = $key,
            'product' => $ctx['product_id'] = $key,
            'document' => match ($a['owner_type'] ?? null) {
                'order' => $ctx['order_id'] = $a['owner_id'],
                'order_search' => $ctx['order_search_id'] = $a['owner_id'],
                default => null,
            },
            default => [$ctx['order_id'], $ctx['order_search_id']] = [$a['order_id'] ?? null, $a['order_search_id'] ?? null],
        };

        if ($ctx['order_search_id'] && (! $ctx['order_id'] || ! $ctx['product_id'])) {
            $search = DB::table('order_searches')->where('id', $ctx['order_search_id'])->first(['order_id', 'product_id']);
            $ctx['order_id'] ??= $search?->order_id;
            $ctx['product_id'] ??= $search?->product_id;
        }
        if ($ctx['order_id'] && ! $ctx['applicant_id']) {
            $ctx['applicant_id'] = DB::table('orders')->where('id', $ctx['order_id'])->value('applicant_id');
        }

        return $ctx;
    }

    /** @return array{0: ?string, 1: ?int, 2: ?string} */
    protected static function resolveActor(?Model $actor): array
    {
        // Signed in as a client user: the staff member is the one acting.
        $imp = request()->is('portal', 'portal/*') ? Impersonation::current() : null;
        if ($imp && ($actor === null || ($actor instanceof ClientUser && $actor->getKey() === $imp['user_id']))
            && ($staff = Auth::guard('staff')->user())) {
            return ['staff', $staff->getKey(), Impersonation::actorName($staff->name)];
        }

        // One browser can be signed in to both areas: the area of the request decides who is acting.
        $actor ??= static::$defaultActor ?? (request()->is('portal', 'portal/*')
            ? (Auth::guard('client')->user() ?? Auth::guard('staff')->user())
            : (Auth::guard('staff')->user() ?? Auth::guard('client')->user()));

        return match (true) {
            $actor instanceof StaffUser => ['staff', $actor->getKey(), $actor->name],
            $actor instanceof ClientUser => ['client', $actor->getKey(), $actor->name],
            $actor instanceof Applicant => ['applicant', $actor->getKey(), $actor->fullName()],
            app()->runningInConsole() => ['system', null, 'System'],
            default => [null, null, null],
        };
    }
}
