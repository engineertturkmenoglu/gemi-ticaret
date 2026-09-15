<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use App\Domain\Tenancy\Exceptions\CrossTenantWriteAttempt;
use App\Domain\Tenancy\Exceptions\TenantContextMissing;
use Illuminate\Database\Eloquent\Model;

/**
 * Reference data that is either global (maintained by the platform, company_id NULL) or defined by
 * one tenant. Tenants read both; they can only create rows for themselves. Global rows can only be
 * written in system mode (seeders, platform jobs).
 *
 * @phpstan-require-extends Model
 */
trait SharedOrTenantOwned
{
    public static function bootSharedOrTenantOwned(): void
    {
        static::addGlobalScope(new SharedOrTenantScope);

        static::creating(static function (Model $model): void {
            $context = app(TenantContext::class);
            $attempted = $model->getAttribute('company_id');

            if ($context->isSystem()) {
                return;
            }

            if (! $context->hasCompany()) {
                throw TenantContextMissing::forModel($model::class);
            }

            if ($attempted !== null && (int) $attempted !== $context->companyId()) {
                throw CrossTenantWriteAttempt::forModel($model::class, $attempted, $context->companyId());
            }

            $model->setAttribute('company_id', $context->companyId());
        });

        static::updating(static function (Model $model): void {
            $context = app(TenantContext::class);

            if ($model->isDirty('company_id')) {
                throw CrossTenantWriteAttempt::reassignment($model::class);
            }

            if (! $context->isSystem() && $model->getOriginal('company_id') !== $context->companyId()) {
                throw CrossTenantWriteAttempt::forModel($model::class, $model->getOriginal('company_id'), $context->companyId());
            }
        });
    }

    public function isGlobal(): bool
    {
        return $this->getAttribute('company_id') === null;
    }

    public function isOwnedByCurrentTenant(): bool
    {
        $companyId = app(TenantContext::class)->companyId();

        return $companyId !== null && $this->getAttribute('company_id') === $companyId;
    }
}
