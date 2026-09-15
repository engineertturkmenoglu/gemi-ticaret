<?php

declare(strict_types=1);

namespace App\Domain\Evidence\Actions;

use App\Domain\Document\Actions\StoreDocument;
use App\Domain\Document\Enums\DocumentType;
use App\Domain\Document\Exceptions\DocumentRejected;
use App\Domain\Evidence\Enums\PhotoFlag;
use App\Domain\Evidence\Exceptions\PhotoRejected;
use App\Domain\Evidence\Services\PhotoMetadataReader;
use App\Domain\Evidence\Services\PhotoVerifier;
use App\Domain\Evidence\ValueObjects\GeoPoint;
use App\Domain\Reconciliation\Enums\MeasurementPoint;
use App\Models\Document;
use App\Models\MeasurementEvent;
use App\Models\PhotoEvidence;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\UploadedFile;

/**
 * Attaches a weighbridge ticket photo to a measurement and records what its EXIF data says about
 * where and when it was taken. The measurement is not modified; the photo file is a document of
 * the operation (stored once even when the same photo is attached again).
 */
final readonly class AttachTicketPhoto
{
    public const array IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/heic'];

    public function __construct(
        private ConnectionInterface $db,
        private StoreDocument $documents,
        private PhotoMetadataReader $reader,
        private PhotoVerifier $verifier,
    ) {}

    public function __invoke(User $actor, MeasurementEvent $measurement, UploadedFile $file): PhotoEvidence
    {
        $leg = $measurement->loadMissing('leg.operation.dischargePort')->leg;
        if ($leg === null || ! in_array($measurement->point, [MeasurementPoint::WeighbridgePort, MeasurementPoint::WeighbridgeDestination], true)) {
            throw new PhotoRejected('evidence.errors.not_a_ticket');
        }

        $path = (string) $file->getRealPath();
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        if (! in_array($mime, self::IMAGE_TYPES, true)) {
            throw new PhotoRejected('evidence.errors.not_an_image');
        }

        $sha256 = (string) hash_file('sha256', $path);
        if (PhotoEvidence::query()->where('measurement_event_id', $measurement->id)->where('sha256', $sha256)->exists()) {
            throw new PhotoRejected('evidence.errors.already_attached');
        }
        // The same picture evidencing another weighing is itself a fraud indicator.
        $reused = PhotoEvidence::query()->where('sha256', $sha256)->where('measurement_event_id', '!=', $measurement->id)->exists();

        $operation = $leg->operation;
        $port = $operation->dischargePort;

        try {
            /** @var Document $document */
            $document = $operation->documents()->where('sha256', $sha256)->first()
                ?? ($this->documents)($actor, $operation, $file, DocumentType::WeighbridgeTicket,
                    __('evidence.document_title', ['vehicle' => $leg->vehicle_display, 'sequence' => $leg->sequence]));
        } catch (DocumentRejected $e) {
            throw new PhotoRejected($e->translationKey);
        }

        $metadata = $this->reader->read($path, $mime, $port->zone());
        $portPoint = GeoPoint::tryFrom($port->latitude, $port->longitude);
        [$reference, $source] = match (true) {
            $measurement->latitude !== null && $measurement->longitude !== null => [new GeoPoint($measurement->latitude, $measurement->longitude), 'device'],
            $measurement->point === MeasurementPoint::WeighbridgePort && $portPoint !== null => [$portPoint, 'port'],
            default => [null, null],
        };

        $result = $this->verifier->verify(
            $metadata,
            $measurement->measured_at,
            CarbonImmutable::now('UTC'),
            $reference,
            $portPoint,
            $measurement->point === MeasurementPoint::WeighbridgeDestination,
            $reused,
        );

        return $this->db->transaction(function () use ($actor, $measurement, $document, $sha256, $metadata, $reference, $source, $result): PhotoEvidence {
            $evidence = new PhotoEvidence;
            $evidence->forceFill([
                'measurement_event_id' => $measurement->id,
                'document_id' => $document->id,
                'sha256' => $sha256,
                'status' => $result->status,
                'flags' => array_map(fn (PhotoFlag $f) => $f->value, $result->flags),
                'captured_at' => $metadata->capturedAt,
                'capture_offset_known' => $metadata->offsetKnown,
                'latitude' => $metadata->latitude,
                'longitude' => $metadata->longitude,
                'reference_latitude' => $reference?->latitude,
                'reference_longitude' => $reference?->longitude,
                'reference_source' => $source,
                'distance_m' => $result->distanceM,
                'port_distance_m' => $result->portDistanceM,
                'time_delta_seconds' => $result->timeDeltaSeconds,
                'camera_make' => $metadata->make,
                'camera_model' => $metadata->model,
                'software' => $metadata->software,
                'uploaded_by_user_id' => $actor->id,
            ])->save();

            return $evidence;
        });
    }
}
