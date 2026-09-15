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
use Database\Seeders\Support\ExifJpeg;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;

/**
 * Around 300 truck trips for MV Aurora from Iskenderun port to the steel works, deterministic
 * (seeded RNG), with a handful of intentional anomalies for the reconciliation demo:
 * large shortages, one suspicious gain, unregistered plates, an overloaded truck and a truck in transit
 * for too long.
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
        });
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
