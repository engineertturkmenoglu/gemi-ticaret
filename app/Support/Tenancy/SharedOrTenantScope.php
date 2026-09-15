<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Global reference rows (company_id NULL) plus the current tenant's own rows. Fails closed like
 * CompanyScope when no tenant is resolved.
 *
 * @implements Scope<Model>
 */
final class SharedOrTenantScope implements Scope
{
    /**
     * @param  Builder<covariant Model>  $builder
     */
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(TenantContext::class);

        if ($context->isSystem()) {
            return;
        }

        $companyId = $context->requireCompanyId($model::class);
        $column = $model->qualifyColumn('company_id');

        $builder->where(fn (Builder $q) => $q->whereNull($column)->orWhere($column, $companyId));
    }
}
