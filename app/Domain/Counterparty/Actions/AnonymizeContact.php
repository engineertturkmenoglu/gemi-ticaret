<?php

declare(strict_types=1);

namespace App\Domain\Counterparty\Actions;

use App\Models\CounterpartyContact;

/**
 * Right to erasure (KVKK art. 7 / GDPR art. 17): removes the personal data of a contact while the
 * record (and references from operations or correspondence) remains. Irreversible.
 */
final class AnonymizeContact
{
    public function __invoke(CounterpartyContact $contact): void
    {
        if ($contact->isAnonymized()) {
            return;
        }

        $contact->forceFill([
            'name' => CounterpartyContact::ANONYMIZED_NAME,
            'position' => null,
            'email' => null,
            'phone' => null,
            'is_primary' => false,
            'anonymized_at' => now(),
        ])->save();
    }
}
