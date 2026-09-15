<?php

declare(strict_types=1);

namespace App\View\Composers;

use App\Domain\Localization\Services\SupportedLocales;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\View\View;

final readonly class AppLayoutComposer
{
    public function __construct(
        private Request $request,
        private TenantContext $tenant,
        private SupportedLocales $locales,
    ) {}

    public function compose(View $view): void
    {
        $user = $this->request->user();

        $view->with([
            'layoutUser' => $user,
            'currentCompany' => $this->tenant->company(),
            'switchableCompanies' => $user instanceof User
                ? $user->accessibleCompanies()->orderBy('companies.name')->get(['companies.id', 'companies.ulid', 'companies.name'])
                : collect(),
            'textDirection' => $this->locales->direction(app()->getLocale()),
        ]);
    }
}
