<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use App\Domain\Tenancy\Exceptions\CrossTenantWriteAttempt;
use App\Domain\Tenancy\Exceptions\TenantContextMissing;
use App\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Marks a model as tenant-owned: scoped reads, stamped and verified writes.
 *
 * @phpstan-require-extends Model
 */
trait BelongsToCompany
{
    public static function bootBelongsToCompany(): void
    {
        static::addGlobalScope(new CompanyScope);

        static::creating(static function (Model $model): void {
            $context = app(TenantContext::class);
            $attempted = $model->getAttribute('company_id');

            if ($context->hasCompany()) {
                if ($attempted !== null && (int) $attempted !== $context->companyId()) {
                    throw CrossTenantWriteAttempt::forModel($model::class, $attempted, $context->companyId());
                }

                $model->setAttribute('company_id', $context->companyId());

                return;
            }

            // Platform code may create records for an explicit company, never implicitly.
            if (! $context->isSystem() || $attempted === null) {
                throw TenantContextMissing::forModel($model::class);
            }
        });

        static::updating(static function (Model $model): void {
            if ($model->isDirty('company_id')) {
                throw CrossTenantWriteAttempt::reassignment($model::class);
            }
        });
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
