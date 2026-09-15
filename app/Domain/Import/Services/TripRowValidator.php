<?php

declare(strict_types=1);

namespace App\Domain\Import\Services;

use App\Domain\Import\Enums\ImportRowStatus;
use App\Domain\Import\Enums\TripImportField as F;
use App\Domain\Logistics\Exceptions\InvalidTrip;
use App\Domain\Logistics\Services\IdentifierNormalizer;
use App\Domain\Logistics\ValueObjects\WeighbridgeReading;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Models\Operation;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Checks one mapped trip row with the same rules as live capture and produces normalized values
 * plus a fingerprint that identifies the trip across files.
 */
final readonly class TripRowValidator
{
    private const int FUTURE_TOLERANCE_MINUTES = 30;

    private const string MAX_WEIGHT = '999999';

    public function __construct(
        private CellParser $cells,
        private IdentifierNormalizer $normalizer,
    ) {}

    /**
     * @param  list<string|DateTimeInterface>  $cells
     * @param  array<string, int>  $mapping  field => column index
     * @param  array<string, string>  $carriers  lower-cased name => ulid
     * @param  array<string, string>  $drivers  lower-cased name => ulid
     * @return array{status: ImportRowStatus, data: array<string, string|null>, errors: list<string>, warnings: list<string>, fingerprint: string}
     */
    public function validate(
        Operation $operation,
        array $cells,
        array $mapping,
        UnitOfMeasure $unit,
        string $dateFormat,
        string $decimalSeparator,
        array $carriers,
        array $drivers,
    ): array {
        $zone = $operation->dischargePort->zone();
        $errors = [];
        $warnings = [];
        $cell = fn (F $field): string|DateTimeInterface => isset($mapping[$field->value]) ? ($cells[$mapping[$field->value]] ?? '') : '';
        $text = function (F $field, int $max) use ($cell, &$errors): ?string {
            $value = $cell($field);
            $value = $value instanceof DateTimeInterface ? $value->format('Y-m-d H:i') : trim($value);
            if (mb_strlen($value) > $max) {
                $errors[] = (string) __('imports.row_errors.too_long', ['field' => $field->label(), 'max' => $max]);

                return null;
            }

            return $value === '' ? null : $value;
        };

        $data = [
            'vehicle' => $text(F::Vehicle, 40),
            'trailer' => $text(F::Trailer, 40),
            'carrier_name' => $text(F::Carrier, 150),
            'carrier' => null,
            'driver_name' => $text(F::Driver, 150),
            'driver' => null,
            'waybill_number' => $text(F::WaybillNumber, 60),
            'seals' => $text(F::Seals, 500),
            'unit' => $unit->value,
            'port_ticket' => $text(F::PortTicket, 60),
            'dest_ticket' => $text(F::DestTicket, 60),
        ];

        if ($data['vehicle'] === null) {
            $errors[] = (string) __('imports.row_errors.required', ['field' => F::Vehicle->label()]);
        } elseif (strlen($this->normalizer->normalize($data['vehicle'])) < 2) {
            $errors[] = (string) __('logistics.errors.identifier_invalid').' ('.F::Vehicle->label().')';
        }

        if ($data['carrier_name'] !== null) {
            $data['carrier'] = $carriers[mb_strtolower($data['carrier_name'])] ?? null;
            if ($data['carrier'] === null) {
                $warnings[] = (string) __('imports.row_warnings.unknown_carrier', ['name' => $data['carrier_name']]);
            }
        }
        if ($data['driver_name'] !== null) {
            $data['driver'] = $drivers[mb_strtolower($data['driver_name'])] ?? null;
            if ($data['driver'] === null) {
                $warnings[] = (string) __('imports.row_warnings.unknown_driver', ['name' => $data['driver_name']]);
            }
        }

        $now = CarbonImmutable::now('UTC');
        $portAt = $this->time($cell(F::PortMeasuredAt), F::PortMeasuredAt, $dateFormat, $zone, $errors, required: true);
        $port = $this->reading(F::PortGross, F::PortTare, F::PortNet, $cell, $decimalSeparator, $unit, $errors, required: true);

        $destAt = $this->time($cell(F::DestMeasuredAt), F::DestMeasuredAt, $dateFormat, $zone, $errors, required: false);
        $destHasWeights = $this->filled($cell(F::DestGross)) || $this->filled($cell(F::DestTare)) || $this->filled($cell(F::DestNet));
        $dest = null;
        if ($destAt !== null || $destHasWeights) {
            if ($destAt === null && ! $this->filled($cell(F::DestMeasuredAt))) {
                $errors[] = (string) __('imports.row_errors.required', ['field' => F::DestMeasuredAt->label()]);
            }
            $dest = $this->reading(F::DestGross, F::DestTare, F::DestNet, $cell, $decimalSeparator, $unit, $errors, required: true);
        }

        foreach (['port' => $portAt, 'dest' => $destAt] as $point => $at) {
            if ($at !== null && $at->greaterThan($now->addMinutes(self::FUTURE_TOLERANCE_MINUTES))) {
                $errors[] = (string) __('trips.errors.future').' ('.($point === 'port' ? F::PortMeasuredAt->label() : F::DestMeasuredAt->label()).')';
            }
        }
        if ($portAt !== null && $destAt !== null && $destAt->lessThan($portAt)) {
            $errors[] = (string) __('trips.errors.arrival_before_departure');
        }

        $data['port_measured_at'] = $portAt?->format('Y-m-d H:i:s');
        $data['dest_measured_at'] = $destAt?->format('Y-m-d H:i:s');
        foreach (['port' => $port, 'dest' => $dest] as $point => $reading) {
            $data[$point.'_gross'] = $reading?->gross !== null ? $this->original($cell($point === 'port' ? F::PortGross : F::DestGross), $decimalSeparator) : null;
            $data[$point.'_tare'] = $reading?->tare !== null ? $this->original($cell($point === 'port' ? F::PortTare : F::DestTare), $decimalSeparator) : null;
            $data[$point.'_net'] = $reading !== null && $reading->gross === null ? $reading->originalValue : null;
            $data[$point.'_net_base'] = $reading?->net->toStorage();
        }

        $fingerprint = hash('sha256', (string) json_encode([
            $operation->ulid,
            $this->normalizer->normalize((string) $data['vehicle']),
            $data['port_measured_at'],
            $data['port_net_base'],
            $data['port_ticket'],
        ]));

        return [
            'status' => $errors === [] ? ImportRowStatus::Valid : ImportRowStatus::Invalid,
            'data' => $data,
            'errors' => array_values(array_unique($errors)),
            'warnings' => $warnings,
            'fingerprint' => $fingerprint,
        ];
    }

    private function filled(string|DateTimeInterface $cell): bool
    {
        return $cell instanceof DateTimeInterface || trim($cell) !== '';
    }

    /**
     * @param  list<string>  $errors
     */
    private function time(string|DateTimeInterface $cell, F $field, string $format, \DateTimeZone $zone, array &$errors, bool $required): ?CarbonImmutable
    {
        $parsed = $this->cells->dateTime($cell, $format, $zone);
        if ($parsed === false) {
            $errors[] = (string) __('imports.row_errors.date', ['field' => $field->label(), 'value' => is_string($cell) ? mb_substr($cell, 0, 40) : '', 'format' => CellParser::DATE_FORMATS[$format] ?? $format]);

            return null;
        }
        if ($parsed === null && $required) {
            $errors[] = (string) __('imports.row_errors.required', ['field' => $field->label()]);
        }

        return $parsed;
    }

    /**
     * @param  callable(F): (string|DateTimeInterface)  $cell
     * @param  list<string>  $errors
     */
    private function reading(F $grossField, F $tareField, F $netField, callable $cell, string $separator, UnitOfMeasure $unit, array &$errors, bool $required): ?WeighbridgeReading
    {
        $values = [];
        foreach (['gross' => $grossField, 'tare' => $tareField, 'net' => $netField] as $key => $field) {
            $value = $this->cells->decimal($cell($field), $separator);
            if ($value === false || ($value !== null && (BigDecimal::of($value)->getScale() > 3 || ! BigDecimal::of($value)->isPositive() || BigDecimal::of($value)->isGreaterThan(self::MAX_WEIGHT)))) {
                $raw = $cell($field);
                $errors[] = (string) __('imports.row_errors.number', ['field' => $field->label(), 'value' => is_string($raw) ? mb_substr($raw, 0, 40) : '']);

                return null;
            }
            $values[$key] = $value;
        }

        if (! $required && $values['gross'] === null && $values['tare'] === null && $values['net'] === null) {
            return null;
        }

        try {
            return WeighbridgeReading::from($values['gross'], $values['tare'], $values['net'], $unit);
        } catch (InvalidTrip $e) {
            $errors[] = (string) __($e->translationKey).' ('.($grossField === F::PortGross ? __('trips.port') : __('trips.destination')).')';

            return null;
        }
    }

    private function original(string|DateTimeInterface $cell, string $separator): ?string
    {
        $value = $this->cells->decimal($cell, $separator);

        return is_string($value) ? $value : null;
    }
}
