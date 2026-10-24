<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Evidence\Actions\AttachTicketPhoto;
use App\Domain\Logistics\Actions\RecordTruckArrival;
use App\Domain\Logistics\Actions\RecordTruckLoad;
use App\Domain\Logistics\DTOs\TruckArrivalData;
use App\Domain\Logistics\DTOs\TruckLoadData;
use App\Domain\Logistics\ValueObjects\WeighbridgeReading;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Reconciliation\Enums\MeasurementPoint;
use App\Models\Company;
use App\Models\Driver;
use App\Models\Operation;
use App\Models\TransportAsset;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Database\Seeders\Support\DemoTripImport;
use Database\Seeders\Support\ExifJpeg;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;

/**
 * Around 300 truck trips for MV Aurora from Iskenderun port to the steel works, deterministic
 * (seeded RNG), with a handful of intentional anomalies for the reconciliation demo:
 * large shortages, one suspicious gain, unregistered plates, an overloaded truck and a truck in transit
 * for too long. A late spreadsheet from the second carrier waits on its preview screen.
 *
 * MV Levant Star's first fourteen hours: trucks captured at the gate and the rest of the day arriving as the
 * second carrier's spreadsheet, two of whose rows are refused.
 */
class DemoTripsSeeder extends Seeder
{
    public const int TRIPS = 300;

    /**
     * Trips whose ticket photos demonstrate the evidence checks: index => [point, scenario].
     */
    private const array PHOTOS = [
        3 => ['port', 'consistent'], 4 => ['port', 'consistent'], 5 => ['dest', 'works'],
        37 => ['dest', 'at_port'], 88 => ['dest', 'edited'], 151 => ['port', 'far'], 152 => ['port', 'reused'],
        260 => ['dest', 'no_exif'],
    ];

    public function run(RecordTruckLoad $load, RecordTruckArrival $arrive, AttachTicketPhoto $attach, TenantContext $tenant): void
    {
        $atlas = Company::query()->where('slug', 'atlas-commodities')->sole();
        $field = User::query()->where('email', 'field@atlas-commodities.test')->sole();
        mt_srand(2026);

        $tenant->runForCompany($atlas, function () use ($load, $arrive, $attach, $field): void {
            $aurora = Operation::query()->where('title', 'MV Aurora — steam coal Q3')->sole();
            $trucks = TransportAsset::query()->with('carrier')->where('kind', 'truck')->orderBy('id')->get();
            $drivers = Driver::query()->orderBy('id')->get();
            $commenced = ($aurora->eta_discharge ?? CarbonImmutable::now('UTC')->subDays(4))->addHours(24);
            $now = CarbonImmutable::now('UTC');
            $window = max(1, $commenced->diffInMinutes($now->subHours(2)));

            $anomalies = [37 => -1450, 88 => -920, 151 => -610, 203 => 410, 260 => -1180];
            $unregistered = [64 => '34 KLM 482', 219 => '01 ADN 77'];
            $stuck = 180;
            // One truck loaded well above its 34 t registered capacity.
            $overloaded = [111 => 36400];

            for ($i = 0; $i < self::TRIPS; $i++) {
                $departed = $commenced->addMinutes((int) floor($window * $i / self::TRIPS) + mt_rand(0, 9));
                // No trucks during the recorded weather stoppage (hours 16–22.5 after commencement).
                $hoursIn = $departed->diffInHours($commenced);
                if ($hoursIn >= 16 && $hoursIn < 23) {
                    $departed = $departed->addHours(7);
                }
                if ($departed->greaterThan($now->subMinutes(5))) {
                    break;
                }

                /** @var TransportAsset $truck */
                $truck = $trucks[$i % $trucks->count()];
                $tare = 13800 + mt_rand(0, 900);
                $net = 30500 + mt_rand(0, 2200);
                $net = $overloaded[$i] ?? $net;
                $leg = $load($field, $aurora, new TruckLoadData(
                    vehicle: $unregistered[$i] ?? $truck->display_identifier,
                    reading: WeighbridgeReading::from((string) ($tare + $net), (string) $tare, null, UnitOfMeasure::Kilogram),
                    measuredAt: $departed,
                    carrier: $truck->carrier,
                    driver: $drivers[$i % $drivers->count()],
                    ticketNumber: sprintf('ISK-P-%05d', 1000 + $i),
                    waybillNumber: sprintf('IRS-%06d', 500000 + $i),
                    destination: 'Iskenderun Steel Works stockyard',
                    sealNumbers: [sprintf('AS%06d', 700000 + $i)],
                ));

                $arrivedAt = $departed->addMinutes(80 + mt_rand(0, 50));
                if ($i === $stuck || $arrivedAt->greaterThan($now)) {
                    continue; // still in transit (the stuck one is far overdue)
                }

                // Normal weighbridge noise of ±60 kg with a slight handling loss; anomalies override.
                $destinationNet = $net + ($anomalies[$i] ?? (mt_rand(-60, 40)));
                $arrive($field, $leg, new TruckArrivalData(
                    reading: WeighbridgeReading::from((string) ($tare + $destinationNet), (string) $tare, null, UnitOfMeasure::Kilogram),
                    measuredAt: $arrivedAt,
                    ticketNumber: sprintf('ISC-D-%05d', 3000 + $i),
                ));
            }

            $this->attachPhotos($attach, $field, $aurora);
            $this->lateSpreadsheet($aurora, $trucks, $drivers, $now);
            $this->levantStar($load, $arrive, $field, $trucks, $drivers, $now);
        });
    }

    /**
     * Hatay Nakliyat's last shift on the MV Aurora, sent as a spreadsheet and not yet committed: the coordinator
     * still has to look at the two rows it refuses.
     *
     * @param  Collection<int, TransportAsset>  $trucks
     * @param  Collection<int, Driver>  $drivers
     */
    private function lateSpreadsheet(Operation $aurora, $trucks, $drivers, CarbonImmutable $now): void
    {
        $coordinator = User::query()->where('email', 'logistics@atlas-commodities.test')->sole();
        $hatay = $trucks->filter(fn (TransportAsset $t) => $t->carrier?->name === 'Hatay Nakliyat')->values();
        $rows = [];
        for ($i = 0; $i < 12; $i++) {
            /** @var TransportAsset $truck */
            $truck = $hatay[$i % $hatay->count()];
            /** @var Driver $driver */
            $driver = $drivers[($i + 14) % $drivers->count()];
            $loaded = $now->subHours(9)->addMinutes($i * 22);
            $tare = 14100 + ($i * 53) % 700;
            $net = 30800 + ($i * 211) % 1600;
            $rows[] = DemoTripImport::row((string) $truck->display_identifier, 'Hatay Nakliyat', $driver->full_name,
                sprintf('HN-IRS-%05d', 8800 + $i), $loaded, $tare + $net, $tare, sprintf('ISK-P-%05d', 2400 + $i), $loaded->addMinutes(95), $net - 20 - ($i % 3) * 15, sprintf('ISC-D-%05d', 4400 + $i));
        }
        // What a spreadsheet typed by hand at the gate looks like: a plate left blank, an arrival before departure.
        $rows[] = ['', 'Hatay Nakliyat', '', 'HN-IRS-08812', $now->subHours(5)->setTimezone('Europe/Istanbul')->format('d.m.Y H:i'), '45,210', '14,300', '', 'ISK-P-02412', '', '', ''];
        $rows[] = ['31 HN 103', 'Hatay Nakliyat', '', 'HN-IRS-08813', $now->subHours(4)->setTimezone('Europe/Istanbul')->format('d.m.Y H:i'), '45,870', '14,220', '', 'ISK-P-02413', $now->subHours(5)->setTimezone('Europe/Istanbul')->format('d.m.Y H:i'), '31,610', 'ISC-D-04413'];

        DemoTripImport::run($coordinator, $aurora, 'hatay-nakliyat-aurora-vardiya-3.csv', $rows, commit: false);
    }

    /**
     * @param  Collection<int, TransportAsset>  $trucks
     * @param  Collection<int, Driver>  $drivers
     */
    private function levantStar(RecordTruckLoad $load, RecordTruckArrival $arrive, User $field, $trucks, $drivers, CarbonImmutable $now): void
    {
        $levant = Operation::query()->where('title', 'MV Levant Star — steam coal')->sole();
        $eta = $levant->eta_discharge ?? $now->subHours(30);
        $commenced = $eta->addHours(16);
        // The receiver's stockyard was full for two hours (see the SOF): no truck left the port meanwhile.
        $yardFrom = $eta->addHours(22);
        $yardTo = $eta->addHours(24);
        $anadolu = $trucks->filter(fn (TransportAsset $t) => $t->carrier?->name === 'Anadolu Lojistik')->values();

        $departed = $commenced->addMinutes(12);
        for ($i = 0; $i < 48 && $departed->lessThan($now->subHours(4)); $i++) {
            if ($departed->betweenIncluded($yardFrom, $yardTo)) {
                $departed = $yardTo->addMinutes(10);
            }
            /** @var TransportAsset $truck */
            $truck = $anadolu[$i % $anadolu->count()];
            $tare = 13900 + mt_rand(0, 800);
            $net = 30600 + mt_rand(0, 2000);
            $leg = $load($field, $levant, new TruckLoadData(
                vehicle: $i === 33 ? '06 BRK 315' : (string) $truck->display_identifier,
                reading: WeighbridgeReading::from((string) ($tare + $net), (string) $tare, null, UnitOfMeasure::Kilogram),
                measuredAt: $departed,
                carrier: $truck->carrier,
                driver: $drivers[$i % $drivers->count()],
                ticketNumber: sprintf('ISK-P-%05d', 6000 + $i),
                waybillNumber: sprintf('IRS-%06d', 610000 + $i),
                destination: 'Iskenderun Steel Works stockyard',
                sealNumbers: [sprintf('AS%06d', 760000 + $i)],
            ));

            $arrivedAt = $departed->addMinutes(85 + mt_rand(0, 40));
            if ($arrivedAt->lessThan($now)) {
                $arrive($field, $leg, new TruckArrivalData(
                    reading: WeighbridgeReading::from((string) ($tare + $net + ($i === 17 ? -780 : mt_rand(-60, 40))), (string) $tare, null, UnitOfMeasure::Kilogram),
                    measuredAt: $arrivedAt,
                    ticketNumber: sprintf('ISC-D-%05d', 6500 + $i),
                ));
            }
            $departed = $departed->addMinutes(12 + mt_rand(0, 6));
        }

        // The last four hours came in as Hatay Nakliyat's spreadsheet; two rows were refused and are in its error report.
        $coordinator = User::query()->where('email', 'logistics@atlas-commodities.test')->sole();
        $hatay = $trucks->filter(fn (TransportAsset $t) => $t->carrier?->name === 'Hatay Nakliyat')->values();
        $rows = [];
        for ($i = 0; $i < 18; $i++) {
            /** @var TransportAsset $truck */
            $truck = $hatay[$i % $hatay->count()];
            /** @var Driver $driver */
            $driver = $drivers[($i + 14) % $drivers->count()];
            $loaded = $now->subHours(4)->addMinutes($i * 12);
            $tare = 14000 + ($i * 71) % 800;
            $net = 30900 + ($i * 173) % 1700;
            $arrived = $loaded->addMinutes(90 + ($i % 4) * 7);
            $rows[] = DemoTripImport::row((string) $truck->display_identifier, 'Hatay Nakliyat', $driver->full_name,
                sprintf('HN-IRS-%05d', 9100 + $i), $loaded, $tare + $net, $tare, sprintf('ISK-P-%05d', 6100 + $i),
                $arrived->lessThan($now) ? $arrived : null, $arrived->lessThan($now) ? $net - 25 - ($i % 3) * 10 : null, $arrived->lessThan($now) ? sprintf('ISC-D-%05d', 6600 + $i) : null);
        }
        $rows[] = ['31 HN 105', 'Hatay Nakliyat', '', 'HN-IRS-09118', $now->subHours(2)->setTimezone('Europe/Istanbul')->format('d.m.Y H:i'), '45,630', '14,050', '', 'ISK-P-06118', $now->subHours(3)->setTimezone('Europe/Istanbul')->format('d.m.Y H:i'), '31,540', 'ISC-D-06618'];
        $rows[] = ['31 HN 104', 'Hatay Nakliyat', '', 'HN-IRS-09119', $now->subHours(1)->setTimezone('Europe/Istanbul')->format('d.m.Y H:i'), 'kırk beş', '14,180', '', 'ISK-P-06119', '', '', ''];

        DemoTripImport::run($coordinator, $levant, 'hatay-nakliyat-levant-star-gun-1.csv', $rows);
    }

    private function attachPhotos(AttachTicketPhoto $attach, User $field, Operation $aurora): void
    {
        $legs = $aurora->transportLegs()->with('measurements')->whereIn('sequence', array_map(fn (int $i) => $i + 1, array_keys(self::PHOTOS)))->get()->keyBy('sequence');
        $port = ['lat' => 36.5872, 'lng' => 36.1735];
        // The steel works stockyard, about 9 km along the coast from the port.
        $works = ['lat' => 36.6520, 'lng' => 36.2210];
        $shared = null;

        foreach (self::PHOTOS as $i => [$point, $scenario]) {
            $leg = $legs->get($i + 1);
            $measurement = $leg?->measurementAt($point === 'port' ? MeasurementPoint::WeighbridgePort : MeasurementPoint::WeighbridgeDestination);
            if ($leg === null || $measurement === null) {
                continue;
            }

            $taken = $measurement->measured_at->setTimezone('Europe/Istanbul')->addMinutes(2);
            $tags = ['make' => 'Samsung', 'model' => 'SM-A546B', 'software' => 'A546BXXU5CXB1', 'original' => $taken->format('Y:m:d H:i:s'), 'modified' => $taken->format('Y:m:d H:i:s'), 'offset' => '+03:00'];
            $tags = [...$tags, ...match ($scenario) {
                'consistent', 'reused' => $port,
                'works' => $works,
                'at_port' => $port,
                'edited' => [...$works, 'software' => 'Adobe Photoshop 25.1', 'modified' => $taken->addHours(3)->format('Y:m:d H:i:s')],
                'far' => ['lat' => 36.7950, 'lng' => 34.6400],
                default => [],
            }];

            $bytes = match ($scenario) {
                'no_exif' => ExifJpeg::make([], (string) $leg->vehicle_display),
                'reused' => $shared ?? ExifJpeg::make($tags, 'SHARED'),
                default => ExifJpeg::make($tags, $leg->vehicle_display.' '.$measurement->ticket_number),
            };
            if ($scenario === 'consistent' && $shared === null) {
                $shared = $bytes;
            }

            $path = tempnam(sys_get_temp_dir(), 'ticket');
            file_put_contents($path, $bytes);
            $attach($field, $measurement, new UploadedFile($path, sprintf('ticket-%d-%s.jpg', $leg->sequence, $point), 'image/jpeg', null, true));
            @unlink($path);
        }
    }
}
