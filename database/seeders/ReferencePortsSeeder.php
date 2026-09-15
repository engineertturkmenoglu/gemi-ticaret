<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Port;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;

/**
 * Curated global reference ports (UN/LOCODE, IANA timezone, approximate coordinates) focused on dry
 * bulk and Mediterranean/Black Sea trade. Idempotent: safe to run on every deploy. Tenants add any
 * missing port, terminal or jetty themselves. Full UN/LOCODE import is a Phase 8 integration.
 */
class ReferencePortsSeeder extends Seeder
{
    /**
     * @var list<array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string}>
     */
    private const array PORTS = [
        // UN/LOCODE, name, country, timezone, lat, lng
        ['TRISK', 'Iskenderun', 'TR', 'Europe/Istanbul', '36.587000', '36.173000'],
        ['TRMER', 'Mersin', 'TR', 'Europe/Istanbul', '36.795000', '34.640000'],
        ['TRIZM', 'Izmir', 'TR', 'Europe/Istanbul', '38.443000', '27.150000'],
        ['TRALI', 'Aliağa', 'TR', 'Europe/Istanbul', '38.800000', '26.970000'],
        ['TRAMR', 'Ambarlı', 'TR', 'Europe/Istanbul', '40.970000', '28.690000'],
        ['TRGEM', 'Gemlik', 'TR', 'Europe/Istanbul', '40.430000', '29.120000'],
        ['TRSSX', 'Samsun', 'TR', 'Europe/Istanbul', '41.300000', '36.340000'],
        ['ITTAR', 'Taranto', 'IT', 'Europe/Rome', '40.470000', '17.200000'],
        ['ITRAN', 'Ravenna', 'IT', 'Europe/Rome', '44.490000', '12.280000'],
        ['ITGOA', 'Genoa', 'IT', 'Europe/Rome', '44.405000', '8.910000'],
        ['ITTRS', 'Trieste', 'IT', 'Europe/Rome', '45.640000', '13.760000'],
        ['GRPIR', 'Piraeus', 'GR', 'Europe/Athens', '37.940000', '23.630000'],
        ['ROCND', 'Constanța', 'RO', 'Europe/Bucharest', '44.170000', '28.650000'],
        ['RUNVS', 'Novorossiysk', 'RU', 'Europe/Moscow', '44.720000', '37.790000'],
        ['EGALY', 'Alexandria', 'EG', 'Africa/Cairo', '31.190000', '29.870000'],
        ['MACAS', 'Casablanca', 'MA', 'Africa/Casablanca', '33.600000', '-7.610000'],
        ['ESBCN', 'Barcelona', 'ES', 'Europe/Madrid', '41.350000', '2.160000'],
        ['ESVLC', 'Valencia', 'ES', 'Europe/Madrid', '39.440000', '-0.320000'],
        ['FRFOS', 'Fos-sur-Mer', 'FR', 'Europe/Paris', '43.420000', '4.880000'],
        ['NLRTM', 'Rotterdam', 'NL', 'Europe/Amsterdam', '51.950000', '4.140000'],
        ['BEANR', 'Antwerp', 'BE', 'Europe/Brussels', '51.270000', '4.380000'],
        ['DEHAM', 'Hamburg', 'DE', 'Europe/Berlin', '53.540000', '9.970000'],
        ['PLGDN', 'Gdańsk', 'PL', 'Europe/Warsaw', '54.400000', '18.670000'],
        ['ZARCB', 'Richards Bay', 'ZA', 'Africa/Johannesburg', '-28.800000', '32.090000'],
        ['AUNTL', 'Newcastle', 'AU', 'Australia/Sydney', '-32.920000', '151.780000'],
        ['AUPHE', 'Port Hedland', 'AU', 'Australia/Perth', '-20.310000', '118.580000'],
        ['CNQHD', 'Qinhuangdao', 'CN', 'Asia/Shanghai', '39.920000', '119.600000'],
        ['INPRT', 'Paradip', 'IN', 'Asia/Kolkata', '20.260000', '86.670000'],
        ['SGSIN', 'Singapore', 'SG', 'Asia/Singapore', '1.260000', '103.840000'],
        ['BRSSZ', 'Santos', 'BR', 'America/Sao_Paulo', '-23.970000', '-46.300000'],
        ['USHOU', 'Houston', 'US', 'America/Chicago', '29.730000', '-95.020000'],
        ['USBAL', 'Baltimore', 'US', 'America/New_York', '39.260000', '-76.580000'],
        ['COPBO', 'Puerto Bolívar', 'CO', 'America/Bogota', '12.230000', '-71.960000'],
    ];

    public function run(TenantContext $tenant): void
    {
        $tenant->runAsSystem(function (): void {
            foreach (self::PORTS as [$unlocode, $name, $country, $timezone, $lat, $lng]) {
                $port = Port::query()->whereNull('company_id')->where('unlocode', $unlocode)->first() ?? new Port;
                $port->fill([
                    'unlocode' => $unlocode,
                    'name' => $name,
                    'country_code' => $country,
                    'timezone' => $timezone,
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'is_active' => true,
                ]);

                if ($port->isDirty()) {
                    $port->save();
                }
            }
        });
    }
}
