<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Counterparty\Actions\SaveContact;
use App\Domain\Counterparty\Actions\SaveCounterparty;
use App\Domain\Counterparty\DTOs\ContactData;
use App\Domain\Counterparty\DTOs\CounterpartyData;
use App\Domain\Counterparty\Enums\CounterpartyType as T;
use App\Models\Company;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;

/**
 * Fictional business partners of the MV Aurora coal operation (Italy → Iskenderun).
 */
class DemoCounterpartiesSeeder extends Seeder
{
    public function run(SaveCounterparty $save, SaveContact $saveContact, TenantContext $tenant): void
    {
        $atlas = Company::query()->where('slug', 'atlas-commodities')->sole();
        $owner = User::query()->where('email', 'owner@atlas-commodities.test')->sole();

        $partners = [
            ['Mediterranean Coal Trading', 'Mediterranean Coal Trading S.r.l.', [T::Supplier], 'IT', [['Giulia Ferri', 'Trade operations', 'g.ferri@medcoal.example']]],
            ['Aurora Maritime', 'Aurora Maritime Ltd.', [T::Shipowner], 'GR', [['Nikos Pappas', 'Chartering', 'chartering@aurora-maritime.example']]],
            ['Iskenderun Steel Works', 'İskenderun Çelik Sanayi A.Ş.', [T::Buyer], 'TR', [['Serkan Yılmaz', 'Raw materials', 'serkan.yilmaz@iscelik.example']]],
            ['Levant Survey Services', 'Levant Gözetim Hizmetleri Ltd. Şti.', [T::Surveyor], 'TR', [['Aylin Koç', 'Draft surveyor', 'aylin.koc@levant-survey.example']]],
            ['Hatay Port Agency', 'Hatay Liman Acenteliği A.Ş.', [T::Agent], 'TR', [['Onur Aydın', 'Boarding agent', 'ops@hatay-agency.example']]],
            ['Anadolu Lojistik', 'Anadolu Lojistik Taşımacılık A.Ş.', [T::Carrier], 'TR', [['Mehmet Kara', 'Dispatch', 'dispatch@anadolu-lojistik.example']]],
            ['Hatay Nakliyat', 'Hatay Nakliyat Ltd. Şti.', [T::Carrier], 'TR', []],
            ['Körfez Stevedoring', 'Körfez Yükleme Boşaltma A.Ş.', [T::Stevedore], 'TR', []],
            ['Ege Freight Brokers', null, [T::Broker], 'TR', []],
        ];

        $tenant->runForCompany($atlas, function () use ($partners, $save, $saveContact, $owner): void {
            foreach ($partners as [$name, $legalName, $types, $country, $contacts]) {
                $counterparty = $save($owner, new CounterpartyData(name: $name, types: $types, legalName: $legalName, countryCode: $country));

                foreach ($contacts as [$person, $position, $email]) {
                    // Demo partners have a single contact, who is the primary one.
                    $saveContact($counterparty, new ContactData(name: $person, position: $position, email: $email, isPrimary: true));
                }
            }
        });
    }
}
