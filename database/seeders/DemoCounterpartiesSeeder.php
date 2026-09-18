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

        // Fictional companies with structurally real identifiers: Turkish VKN is 10 digits and MERSİS 16,
        // Italian P.IVA 11, Greek AFM 9; telephone numbers use each country's own code and a reserved range.
        $partners = [
            ['Mediterranean Coal Trading', 'Mediterranean Coal Trading S.r.l.', [T::Supplier], 'IT',
                'IT04517820726', 'TA-198442', 'trade@medcoal.example', '+39 099 555 0142',
                'https://medcoal.example', 'Via Cristoforo Colombo 118, 74121 Taranto, Italia',
                [['Giulia Ferri', 'Trade operations', 'g.ferri@medcoal.example', '+39 099 555 0143']]],
            ['Aurora Maritime', 'Aurora Maritime Ltd.', [T::Shipowner], 'GR',
                'EL998317204', 'GEMI-144820701000', 'chartering@aurora-maritime.example', '+30 210 555 0188',
                'https://aurora-maritime.example', 'Akti Miaouli 47, 185 36 Piraeus, Greece',
                [['Nikos Pappas', 'Chartering', 'chartering@aurora-maritime.example', '+30 210 555 0189']]],
            ['Iskenderun Steel Works', 'İskenderun Çelik Sanayi A.Ş.', [T::Buyer], 'TR',
                '4820157693', '0482015769300011', 'hammadde@iscelik.example', '+90 326 555 0110',
                'https://iscelik.example', 'Organize Sanayi Bölgesi 3. Cadde No 14, 31200 İskenderun, Hatay',
                [['Serkan Yılmaz', 'Raw materials', 'serkan.yilmaz@iscelik.example', '+90 326 555 0111']]],
            ['Levant Survey Services', 'Levant Gözetim Hizmetleri Ltd. Şti.', [T::Surveyor], 'TR',
                '6140398725', '0614039872500017', 'ops@levant-survey.example', '+90 326 555 0122',
                'https://levant-survey.example', 'Atatürk Bulvarı 88/A, 31200 İskenderun, Hatay',
                [['Aylin Koç', 'Draft surveyor', 'aylin.koc@levant-survey.example', '+90 532 555 0123']]],
            ['Hatay Port Agency', 'Hatay Liman Acenteliği A.Ş.', [T::Agent], 'TR',
                '2970461583', '0297046158300014', 'ops@hatay-agency.example', '+90 326 555 0130',
                'https://hatay-agency.example', 'Liman Caddesi 12, 31200 İskenderun, Hatay',
                [['Onur Aydın', 'Boarding agent', 'ops@hatay-agency.example', '+90 533 555 0131']]],
            ['Anadolu Lojistik', 'Anadolu Lojistik Taşımacılık A.Ş.', [T::Carrier], 'TR',
                '7310582946', '0731058294600019', 'dispatch@anadolu-lojistik.example', '+90 326 555 0144',
                'https://anadolu-lojistik.example', 'Payas Sanayi Sitesi 4. Blok No 7, 31900 Payas, Hatay',
                [['Mehmet Kara', 'Dispatch', 'dispatch@anadolu-lojistik.example', '+90 530 555 0145']]],
            ['Hatay Nakliyat', 'Hatay Nakliyat Ltd. Şti.', [T::Carrier], 'TR',
                '5061927384', '0506192738400013', 'sevkiyat@hatay-nakliyat.example', '+90 326 555 0156',
                'https://hatay-nakliyat.example', 'Denizciler Mahallesi 12. Sokak No 3, 31300 Arsuz, Hatay',
                [['Kadir Şen', 'Sevkiyat', 'sevkiyat@hatay-nakliyat.example', '+90 535 555 0157']]],
            ['Körfez Stevedoring', 'Körfez Yükleme Boşaltma A.Ş.', [T::Stevedore], 'TR',
                '8452073619', '0845207361900015', 'operasyon@korfez-stevedoring.example', '+90 326 555 0168',
                'https://korfez-stevedoring.example', 'İskenderun Limanı Rıhtım 4, 31200 İskenderun, Hatay',
                [['Barış Demirtaş', 'Vardiya amiri', 'operasyon@korfez-stevedoring.example', '+90 536 555 0169']]],
            ['Ege Freight Brokers', 'Ege Deniz Brokerlik Ltd. Şti.', [T::Broker], 'TR',
                '3907145286', '0390714528600012', 'chartering@ege-brokers.example', '+90 232 555 0172',
                'https://ege-brokers.example', 'Cumhuriyet Bulvarı 140 Kat 5, 35210 Alsancak, İzmir',
                [['Deniz Arslan', 'Chartering broker', 'chartering@ege-brokers.example', '+90 537 555 0173']]],
        ];

        $tenant->runForCompany($atlas, function () use ($partners, $save, $saveContact, $owner): void {
            foreach ($partners as [$name, $legalName, $types, $country, $taxNumber, $registration, $email, $phone, $website, $address, $contacts]) {
                $counterparty = $save($owner, new CounterpartyData(
                    name: $name, types: $types, legalName: $legalName, countryCode: $country,
                    taxNumber: $taxNumber, registrationNumber: $registration,
                    email: $email, phone: $phone, website: $website, address: $address,
                ));

                foreach ($contacts as [$person, $position, $contactEmail, $contactPhone]) {
                    // Demo partners have a single contact, who is the primary one.
                    $saveContact($counterparty, new ContactData(
                        name: $person, position: $position, email: $contactEmail, phone: $contactPhone, isPrimary: true,
                    ));
                }
            }
        });
    }
}
