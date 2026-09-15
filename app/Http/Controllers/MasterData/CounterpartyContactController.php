<?php

declare(strict_types=1);

namespace App\Http\Controllers\MasterData;

use App\Domain\Counterparty\Actions\AnonymizeContact;
use App\Domain\Counterparty\Actions\SaveContact;
use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\ContactRequest;
use App\Models\Counterparty;
use App\Models\CounterpartyContact;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

final class CounterpartyContactController extends Controller
{
    public function store(ContactRequest $request, Counterparty $counterparty, SaveContact $save): RedirectResponse
    {
        $save($counterparty, $request->toData());

        return redirect()->route('counterparties.show', $counterparty)->with('status', __('counterparties.flash.contact_saved'));
    }

    public function update(ContactRequest $request, Counterparty $counterparty, CounterpartyContact $contact, SaveContact $save): RedirectResponse
    {
        abort_unless($contact->counterparty_id === $counterparty->id && ! $contact->isAnonymized(), 404);
        $save($counterparty, $request->toData(), $contact);

        return redirect()->route('counterparties.show', $counterparty)->with('status', __('counterparties.flash.contact_saved'));
    }

    public function anonymize(Counterparty $counterparty, CounterpartyContact $contact, AnonymizeContact $anonymize): RedirectResponse
    {
        Gate::authorize('update', $counterparty);
        abort_unless($contact->counterparty_id === $counterparty->id, 404);

        $anonymize($contact);

        return redirect()->route('counterparties.show', $counterparty)->with('status', __('counterparties.flash.contact_anonymized'));
    }
}
