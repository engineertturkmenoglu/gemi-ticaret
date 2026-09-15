<?php

declare(strict_types=1);

namespace App\Domain\Cargo\Enums;

/**
 * Commodity-agnostic cargo classification (SPEC §3.1). Each type has fundamentally different
 * "source of truth" measurements; the core never assumes weight, trucks or weighbridges.
 */
enum CargoType: string
{
    case BulkDry = 'bulk_dry';
    case BulkLiquid = 'bulk_liquid';
    case Bagged = 'bagged';
    case Breakbulk = 'breakbulk';
    case Containerized = 'containerized';
    case Project = 'project';
    case RoRo = 'roro';

    /**
     * Primary measures that make commercial sense for this cargo type.
     *
     * @return list<PrimaryMeasure>
     */
    public function allowedPrimaryMeasures(): array
    {
        return match ($this) {
            self::BulkDry => [PrimaryMeasure::Weight],
            self::BulkLiquid => [PrimaryMeasure::Volume, PrimaryMeasure::Weight],
            self::Bagged, self::Breakbulk => [PrimaryMeasure::Piece, PrimaryMeasure::Weight],
            self::Containerized => [PrimaryMeasure::Container],
            self::Project, self::RoRo => [PrimaryMeasure::Piece],
        };
    }

    /**
     * Moisture only governs quantity/price for solid cargo reconciled by weight (wet → dry metric tonnes).
     */
    public function canBeMoistureGoverned(PrimaryMeasure $measure): bool
    {
        return $measure === PrimaryMeasure::Weight && in_array($this, [self::BulkDry, self::Bagged], true);
    }

    public function label(): string
    {
        return __('cargo.types.'.$this->value);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
