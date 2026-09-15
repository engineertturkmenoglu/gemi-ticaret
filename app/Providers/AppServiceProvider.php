<?php

declare(strict_types=1);

namespace App\Providers;

use App\Listeners\RecordAuthenticationEvents;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\CompanyMembership;
use App\Models\Counterparty;
use App\Models\CounterpartyContact;
use App\Models\Role;
use App\Models\User;
use App\View\Composers\AppLayoutComposer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Date::use(CarbonImmutable::class);

        // Stable polymorphic names: audit rows (hashed) and role assignments must survive class renames.
        Relation::enforceMorphMap([
            'user' => User::class,
            'company' => Company::class,
            'company_membership' => CompanyMembership::class,
            'company_invitation' => CompanyInvitation::class,
            'role' => Role::class,
            'counterparty' => Counterparty::class,
            'counterparty_contact' => CounterpartyContact::class,
            'audit_log' => AuditLog::class,
        ]);

        // No lazy loading (N+1), no silently discarded attributes, no missing attributes outside production.
        Model::shouldBeStrict(! $this->app->isProduction());
        DB::prohibitDestructiveCommands($this->app->isProduction());

        Password::defaults(fn () => $this->app->isProduction()
            ? Password::min(12)->mixedCase()->numbers()->uncompromised()
            : Password::min(8));

        Event::subscribe(RecordAuthenticationEvents::class);

        View::composer('components.layouts.app', AppLayoutComposer::class);
    }
}
