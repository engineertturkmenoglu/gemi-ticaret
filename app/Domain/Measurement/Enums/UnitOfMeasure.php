<?php

declare(strict_types=1);

namespace App\Domain\Measurement\Enums;

/**
 * Units of measure with exact decimal factors to their dimension's base unit.
 * Sources: international yard and pound agreement (1959) for lb; US customary gallon/barrel.
 */
enum UnitOfMeasure: string
{
    // Mass (base: kilogram)
    case Kilogram = 'kg';
    case MetricTonne = 't';
    case Pound = 'lb';
    case LongTon = 'lt';
    case ShortTon = 'st';

    // Volume (base: litre)
    case Litre = 'l';
    case CubicMetre = 'm3';
    case UsGallon = 'us_gal';
    case UsBarrel = 'bbl';

    // Count (base: piece)
    case Piece = 'pcs';

    public function dimension(): Dimension
    {
        return match ($this) {
            self::Kilogram, self::MetricTonne, self::Pound, self::LongTon, self::ShortTon => Dimension::Mass,
            self::Litre, self::CubicMetre, self::UsGallon, self::UsBarrel => Dimension::Volume,
            self::Piece => Dimension::Count,
        };
    }

    /**
     * How many base units one of this unit is — an exact decimal string, never a float.
     */
    public function factorToBase(): string
    {
        return match ($this) {
            self::Kilogram, self::Litre, self::Piece => '1',
            self::MetricTonne, self::CubicMetre => '1000',
            self::Pound => '0.45359237',
            self::LongTon => '1016.0469088',   // 2240 lb
            self::ShortTon => '907.18474',     // 2000 lb
            self::UsGallon => '3.785411784',   // 231 in³
            self::UsBarrel => '158.987294928', // 42 US gal
        };
    }

    public function symbol(): string
    {
        return __('units.symbols.'.$this->value);
    }

    public function label(): string
    {
        return __('units.names.'.$this->value);
    }

    /**
     * @return list<self>
     */
    public static function forDimension(Dimension $dimension): array
    {
        return array_values(array_filter(self::cases(), static fn (self $u): bool => $u->dimension() === $dimension));
    }

    /**
     * @return array<string, string> value => "Label (symbol)"
     */
    public static function options(Dimension $dimension): array
    {
        $options = [];

        foreach (self::forDimension($dimension) as $unit) {
            $options[$unit->value] = $unit->label().' ('.$unit->symbol().')';
        }

        return $options;
    }
}
