<?php

namespace App\Support;

use App\Models\Applicant;
use App\Models\AuditLog;
use App\Models\ClientUser;
use App\Models\StaffUser;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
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

    /** @return array{0: ?string, 1: ?int, 2: ?string} */
    protected static function resolveActor(?Model $actor): array
    {
        $actor ??= static::$defaultActor ?? Auth::guard('staff')->user() ?? Auth::guard('client')->user();

        return match (true) {
            $actor instanceof StaffUser => ['staff', $actor->getKey(), $actor->name],
            $actor instanceof ClientUser => ['client', $actor->getKey(), $actor->name],
            $actor instanceof Applicant => ['applicant', $actor->getKey(), $actor->fullName()],
            app()->runningInConsole() => ['system', null, 'System'],
            default => [null, null, null],
        };
    }
}
