<?php

declare(strict_types=1);

namespace App\Domain\Import\Enums;

/**
 * Target fields of a truck trip row. One row = one trip: the port weighing and, optionally, the
 * destination weighing.
 */
enum TripImportField: string
{
    case Vehicle = 'vehicle';
    case Trailer = 'trailer';
    case Carrier = 'carrier';
    case Driver = 'driver';
    case WaybillNumber = 'waybill_number';
    case Seals = 'seals';
    case PortMeasuredAt = 'port_measured_at';
    case PortGross = 'port_gross';
    case PortTare = 'port_tare';
    case PortNet = 'port_net';
    case PortTicket = 'port_ticket';
    case DestMeasuredAt = 'dest_measured_at';
    case DestGross = 'dest_gross';
    case DestTare = 'dest_tare';
    case DestNet = 'dest_net';
    case DestTicket = 'dest_ticket';

    public function label(): string
    {
        return __('imports.fields.'.$this->value);
    }

    public function isRequired(): bool
    {
        return in_array($this, [self::Vehicle, self::PortMeasuredAt], true);
    }

    /**
     * Normalized header names recognised automatically (EN/TR). Normalization lower-cases, folds
     * Turkish letters and drops everything but letters and digits.
     *
     * @return list<string>
     */
    public function synonyms(): array
    {
        return match ($this) {
            self::Vehicle => ['vehicle', 'plate', 'truckplate', 'truck', 'plaka', 'aracplaka', 'aracplakasi', 'cekiciplaka', 'arac'],
            self::Trailer => ['trailer', 'trailerplate', 'dorse', 'dorseplaka', 'romork'],
            self::Carrier => ['carrier', 'haulier', 'transporter', 'nakliyeci', 'nakliyefirmasi', 'tasiyici', 'firma'],
            self::Driver => ['driver', 'drivername', 'sofor', 'surucu', 'soforadi'],
            self::WaybillNumber => ['waybill', 'waybillnumber', 'waybillno', 'irsaliye', 'irsaliyeno', 'irsaliyenumarasi'],
            self::Seals => ['seal', 'seals', 'sealnumbers', 'muhur', 'muhurno', 'muhurler'],
            self::PortMeasuredAt => ['loadedat', 'loadtime', 'portdate', 'porttime', 'departure', 'departedat', 'yuklemetarihi', 'yuklemezamani', 'cikistarihi', 'cikiszamani', 'limantartimzamani'],
            self::PortGross => ['portgross', 'loadgross', 'gross', 'limanbrut', 'yuklemebrut', 'brut'],
            self::PortTare => ['porttare', 'loadtare', 'tare', 'limandara', 'yuklemedara', 'dara'],
            self::PortNet => ['portnet', 'loadnet', 'net', 'limannet', 'yuklemenet'],
            self::PortTicket => ['portticket', 'loadticket', 'ticket', 'ticketno', 'limanfis', 'limanfisno', 'kantarfisi', 'fisno'],
            self::DestMeasuredAt => ['arrivedat', 'arrivaltime', 'destinationdate', 'desttime', 'varistarihi', 'variszamani', 'teslimtarihi'],
            self::DestGross => ['destgross', 'destinationgross', 'arrivalgross', 'varisbrut', 'teslimbrut'],
            self::DestTare => ['desttare', 'destinationtare', 'arrivaltare', 'varisdara', 'teslimdara'],
            self::DestNet => ['destnet', 'destinationnet', 'arrivalnet', 'varisnet', 'teslimnet'],
            self::DestTicket => ['destticket', 'destinationticket', 'arrivalticket', 'varisfis', 'varisfisno', 'teslimfisno'],
        };
    }

    public static function normalizeHeader(string $header): string
    {
        $folded = strtr(mb_strtolower(trim($header)), ['ı' => 'i', 'ş' => 's', 'ğ' => 'g', 'ü' => 'u', 'ö' => 'o', 'ç' => 'c', 'â' => 'a', 'î' => 'i', 'û' => 'u']);

        return (string) preg_replace('/[^a-z0-9]+/', '', $folded);
    }

    /**
     * Best-effort column guess: header index per field, each column used at most once.
     *
     * @param  list<string>  $headers
     * @return array<string, int>
     */
    public static function guessMapping(array $headers): array
    {
        $normalized = array_map(self::normalizeHeader(...), $headers);
        $mapping = [];
        $used = [];

        foreach (self::cases() as $field) {
            foreach ($field->synonyms() as $synonym) {
                $index = array_search($synonym, $normalized, true);
                if (is_int($index) && ! isset($used[$index])) {
                    $mapping[$field->value] = $index;
                    $used[$index] = true;
                    break;
                }
            }
        }

        return $mapping;
    }
}
