<?php

declare(strict_types=1);

namespace App\Support\Audit;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditLogger;
use App\Models\Company;
use Illuminate\Database\Eloquent\Model;

/**
 * Records created/updated/deleted diffs of a model on its company's audit chain.
 * Semantic events (login, role permissions changed, …) are recorded explicitly by Actions.
 *
 * @phpstan-require-extends Model
 */
trait Auditable
{
    private static bool $auditingSuspended = false;

    /**
     * For Actions that record a richer semantic event themselves; avoids a duplicate generic diff.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function withoutGenericAudit(callable $callback): mixed
    {
        $previous = self::$auditingSuspended;
        self::$auditingSuspended = true;

        try {
            return $callback();
        } finally {
            self::$auditingSuspended = $previous;
        }
    }

    public static function bootAuditable(): void
    {
        static::created(static function (Model $model): void {
            self::audit($model, AuditEvent::ModelCreated, [], self::auditableValues($model, $model->getAttributes()));
        });

        static::updated(static function (Model $model): void {
            $changes = self::auditableValues($model, $model->getChanges());

            if ($changes === []) {
                return;
            }

            $old = array_intersect_key($model->getOriginal(), $changes);
            self::audit($model, AuditEvent::ModelUpdated, self::auditableValues($model, $old), $changes);
        });

        static::deleted(static function (Model $model): void {
            self::audit($model, AuditEvent::ModelDeleted, self::auditableValues($model, $model->getAttributes()), []);
        });
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    private static function audit(Model $model, AuditEvent $event, array $old, array $new): void
    {
        if (self::$auditingSuspended) {
            return;
        }

        $company = $model instanceof Company ? $model : null;

        app(AuditLogger::class)->record($event, $model, $old, $new, company: $company);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function auditableValues(Model $model, array $values): array
    {
        $ignored = ['id', 'created_at', 'updated_at'];

        $values = array_diff_key($values, array_flip($ignored));

        // Personal data (KVKK/GDPR) is marked as changed but never copied into the immutable trail.
        $personal = defined($model::class.'::PERSONAL_DATA') ? (array) constant($model::class.'::PERSONAL_DATA') : [];
        foreach ($personal as $attribute) {
            if (array_key_exists($attribute, $values)) {
                $values[$attribute] = '[personal data]';
            }
        }

        return array_map(
            static fn (mixed $value): mixed => $value instanceof \BackedEnum ? $value->value : ($value instanceof \DateTimeInterface ? $value->format('Y-m-d\TH:i:s.u\Z') : $value),
            $values,
        );
    }
}
