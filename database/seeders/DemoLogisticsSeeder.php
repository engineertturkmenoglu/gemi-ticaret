<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Logistics\Actions\SaveDriver;
use App\Domain\Logistics\Actions\SaveTransportAsset;
use App\Domain\Logistics\Enums\AssetKind;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Models\Company;
use App\Models\Counterparty;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;

/**
 * Trucks and drivers of the two carriers moving MV Aurora's coal from Iskenderun port to the steel
 * works. Names, plates and ID numbers are fictional.
 */
class DemoLogisticsSeeder extends Seeder
{
    private const array FIRST_NAMES = ['Mehmet', 'Ahmet', 'Mustafa', 'Hasan', 'Hüseyin', 'İbrahim', 'Ali', 'Murat', 'Osman', 'Yusuf', 'Emre', 'Serkan'];

    private const array LAST_NAMES = ['Yılmaz', 'Kaya', 'Demir', 'Şahin', 'Çelik', 'Yıldız', 'Aydın', 'Öztürk', 'Arslan', 'Doğan', 'Kılıç', 'Aslan'];

    public function run(SaveTransportAsset $saveAsset, SaveDriver $saveDriver, TenantContext $tenant): void
    {
        $atlas = Company::query()->where('slug', 'atlas-commodities')->sole();

        $tenant->runForCompany($atlas, function () use ($saveAsset, $saveDriver): void {
            $carriers = [
                [Counterparty::query()->where('name', 'Anadolu Lojistik')->sole(), 14, 'AL'],
                [Counterparty::query()->where('name', 'Hatay Nakliyat')->sole(), 10, 'HN'],
            ];

            $n = 0;
            foreach ($carriers as [$carrier, $count, $letters]) {
                for ($i = 1; $i <= $count; $i++, $n++) {
                    $saveAsset(
                        AssetKind::Truck,
                        sprintf('31 %s %03d', $letters, 100 + $i),
                        $carrier,
                        Quantity::of('32', UnitOfMeasure::MetricTonne),
                        Quantity::of((string) (13.8 + ($i % 5) / 10), UnitOfMeasure::MetricTonne),
                        null,
                    );

                    $saveDriver(
                        self::FIRST_NAMES[$n % 12].' '.self::LAST_NAMES[($n * 7) % 12],
                        $carrier,
                        sprintf('+90532%07d', 1000000 + $n),
                        sprintf('TR-%06d', 400000 + $n),
                        sprintf('%011d', 20000000000 + $n * 137),
                    );
                }
            }
        });
    }
}
