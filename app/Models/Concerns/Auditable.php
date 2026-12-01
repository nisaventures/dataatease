<?php

namespace App\Models\Concerns;

use App\Support\Audit;
use Illuminate\Database\Eloquent\Model;

/**
 * Records every create / update / delete / restore of the model in the
 * audit history with old and new values.
 *
 * Models may declare `protected array $auditExclude = [...]` for columns that
 * must never be written to the log (passwords, secrets, tokens). Hidden
 * attributes are always excluded.
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(function (Model $model) {
            Audit::record('created', $model, [], $model->auditableValues($model->getAttributes()));
        });

        static::updated(function (Model $model) {
            $ignore = array_merge(
                ['updated_at', 'remember_token', 'last_login_at', 'last_login_ip'],
                property_exists($model, 'auditIgnore') ? $model->auditIgnore : [],
            );
            $changes = array_diff_key($model->auditableValues($model->getChanges()), array_flip($ignore));

            if ($changes === []) {
                return;
            }

            $old = array_intersect_key($model->auditableValues($model->getOriginal()), $changes);
            Audit::record('updated', $model, $old, $changes);
        });

        static::deleted(function (Model $model) {
            $event = method_exists($model, 'isForceDeleting') && ! $model->isForceDeleting() ? 'deleted' : 'force_deleted';
            Audit::record($event, $model, $model->auditableValues($model->getOriginal()), []);
        });

        if (method_exists(static::class, 'restored')) {
            static::restored(function (Model $model) {
                Audit::record('restored', $model, [], ['deleted_at' => null]);
            });
        }
    }

    /** Remove secrets and hidden columns before they reach the audit log. */
    public function auditableValues(array $values): array
    {
        $exclude = array_merge(
            ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'],
            $this->getHidden(),
            property_exists($this, 'auditExclude') ? $this->auditExclude : [],
        );

        foreach ($exclude as $key) {
            if (array_key_exists($key, $values)) {
                $values[$key] = '[redacted]';
            }
        }

        return $values;
    }

    /** Company (client) the record belongs to, used to filter the audit log. */
    public function auditCompanyId(): ?int
    {
        return $this->company_id ?? null;
    }
}
