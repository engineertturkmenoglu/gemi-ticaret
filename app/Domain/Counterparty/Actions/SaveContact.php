<?php

declare(strict_types=1);

namespace App\Domain\Counterparty\Actions;

use App\Domain\Counterparty\DTOs\ContactData;
use App\Models\Counterparty;
use App\Models\CounterpartyContact;
use Illuminate\Database\ConnectionInterface;
use LogicException;

final readonly class SaveContact
{
    public function __construct(private ConnectionInterface $db) {}

    public function __invoke(Counterparty $counterparty, ContactData $data, ?CounterpartyContact $contact = null): CounterpartyContact
    {
        if ($contact !== null && ($contact->counterparty_id !== $counterparty->id || $contact->isAnonymized())) {
            throw new LogicException('This contact cannot be edited.');
        }

        return $this->db->transaction(function () use ($counterparty, $data, $contact): CounterpartyContact {
            if ($data->isPrimary) {
                $others = $counterparty->contacts()->where('is_primary', true);
                if ($contact !== null) {
                    $others->whereKeyNot($contact->id);
                }
                $others->each(fn (CounterpartyContact $other) => $other->update(['is_primary' => false]));
            }

            $contact ??= new CounterpartyContact;
            $contact->counterparty_id = $counterparty->id;
            $contact->fill([
                'name' => $data->name,
                'position' => $data->position,
                'email' => $data->email,
                'phone' => $data->phone,
                'is_primary' => $data->isPrimary,
            ])->save();

            return $contact;
        });
    }
}
