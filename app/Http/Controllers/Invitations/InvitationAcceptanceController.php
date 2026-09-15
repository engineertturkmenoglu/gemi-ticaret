<?php

declare(strict_types=1);

namespace App\Http\Controllers\Invitations;

use App\Actions\Fortify\PasswordValidationRules;
use App\Domain\Membership\Actions\AcceptInvitation;
use App\Domain\Membership\Exceptions\MembershipRuleViolation;
use App\Domain\Membership\Services\InvitationLookup;
use App\Domain\Tenancy\Actions\SwitchCompany;
use App\Http\Controllers\Controller;
use App\Models\CompanyInvitation;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

/**
 * Public entry point of an emailed invitation. Works for signed-in users, existing accounts that
 * still need to sign in, and people without an account.
 */
final class InvitationAcceptanceController extends Controller
{
    use PasswordValidationRules;

    public function __construct(private readonly InvitationLookup $lookup) {}

    public function show(Request $request, string $invitation): View
    {
        $found = $this->resolve($request, $invitation);

        if ($found === null || ! $found->isPending()) {
            return view('invitations.unusable');
        }

        $user = $request->user();

        if ($user === null) {
            // After signing in, Fortify sends the user back here.
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return view('invitations.show', [
            'invitation' => $found,
            'token' => (string) $request->query('token'),
            'user' => $user,
            'emailMatches' => $user instanceof User && mb_strtolower($user->email) === $found->email,
            'accountExists' => User::query()->where('email', $found->email)->exists(),
        ]);
    }

    public function accept(Request $request, string $invitation, AcceptInvitation $accept, SwitchCompany $switch): RedirectResponse
    {
        $found = $this->resolve($request, $invitation);
        /** @var User $user */
        $user = $request->user();

        if ($found === null) {
            return redirect()->route('invitations.show', ['invitation' => $invitation, 'token' => $request->input('token')]);
        }

        return $this->complete($request, $found, $user, $accept, $switch);
    }

    public function register(Request $request, string $invitation, AcceptInvitation $accept, SwitchCompany $switch, ConnectionInterface $db): RedirectResponse
    {
        $found = $this->resolve($request, $invitation);

        if ($found === null || ! $found->isPending() || User::query()->where('email', $found->email)->exists()) {
            return redirect()->route('invitations.show', ['invitation' => $invitation, 'token' => $request->input('token')]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'password' => $this->passwordRules(),
        ]);

        $user = $db->transaction(fn (): User => User::query()->create([
            'name' => $validated['name'],
            'email' => $found->email,
            'password' => Hash::make((string) $validated['password']),
        ]));

        Auth::login($user);
        $request->session()->regenerate();

        return $this->complete($request, $found, $user, $accept, $switch);
    }

    private function complete(Request $request, CompanyInvitation $invitation, User $user, AcceptInvitation $accept, SwitchCompany $switch): RedirectResponse
    {
        try {
            $company = $accept($invitation, $user);
        } catch (MembershipRuleViolation $e) {
            return redirect()->route('invitations.show', ['invitation' => $invitation->ulid, 'token' => $request->input('token')])
                ->withErrors(['invitation' => __($e->translationKey)]);
        }

        $switch($user, $company->ulid, $request->session());

        return redirect()->route('dashboard')->with('status', __('members.flash.joined', ['company' => $company->name]));
    }

    private function resolve(Request $request, string $ulid): ?CompanyInvitation
    {
        $token = $request->input('token', $request->query('token'));

        return $this->lookup->find($ulid, is_string($token) ? $token : null);
    }
}
