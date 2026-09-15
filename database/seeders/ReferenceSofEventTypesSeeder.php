<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Laytime\Enums\LaytimeEffect;
use App\Domain\Sof\Enums\SofCategory as C;
use App\Domain\Sof\Enums\SofMilestone as M;
use App\Models\SofEventType;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;

/**
 * System statement-of-facts vocabulary (translated via lang/{locale}/sof.php). Idempotent.
 */
class ReferenceSofEventTypesSeeder extends Seeder
{
    /**
     * @var list<array{0: string, 1: C, 2: M|null, 3: bool}>
     */
    /** Default laytime effect; calculations can override per event with a reason. */
    private const array EXCLUDED_FROM_LAYTIME = ['weather_stoppage', 'equipment_breakdown', 'shifting', 'shore_holiday', 'initial_draft_survey', 'final_draft_survey'];

    private const array TYPES = [
        ['arrived_roads', C::Arrival, M::Arrived, false],
        ['anchored', C::Arrival, null, false],
        ['awaiting_berth', C::Arrival, null, true],
        ['nor_tendered', C::Notice, M::NorTendered, false],
        ['nor_accepted', C::Notice, M::NorAccepted, false],
        ['free_pratique_granted', C::Documentation, null, false],
        ['pilot_on_board', C::Berthing, null, false],
        ['all_fast', C::Berthing, M::Berthed, false],
        ['initial_draft_survey', C::Survey, null, true],
        ['hatches_opened', C::CargoOperation, null, false],
        ['commenced_cargo', C::CargoOperation, M::CommencedCargo, false],
        ['weather_stoppage', C::Stoppage, null, true],
        ['awaiting_trucks', C::Stoppage, null, true],
        ['equipment_breakdown', C::Stoppage, null, true],
        ['shifting', C::Stoppage, null, true],
        ['shore_holiday', C::Stoppage, null, true],
        ['other_stoppage', C::Stoppage, null, true],
        ['completed_cargo', C::CargoOperation, M::CompletedCargo, false],
        ['final_draft_survey', C::Survey, null, true],
        ['documents_on_board', C::Documentation, M::DocumentsOnBoard, false],
        ['sailed', C::Departure, M::Sailed, false],
    ];

    public function run(TenantContext $tenant): void
    {
        $tenant->runAsSystem(function (): void {
            foreach (self::TYPES as $index => [$code, $category, $milestone, $isPeriod]) {
                $type = SofEventType::query()->whereNull('company_id')->where('code', $code)->first() ?? new SofEventType;
                $type->forceFill([
                    'code' => $code,
                    'category' => $category,
                    'milestone' => $milestone,
                    'is_period' => $isPeriod,
                    'laytime_effect' => in_array($code, self::EXCLUDED_FROM_LAYTIME, true) ? LaytimeEffect::Excluded : LaytimeEffect::Counts,
                    'is_active' => true,
                    'sort_order' => ($index + 1) * 10,
                ]);

                if ($type->isDirty()) {
                    $type->save();
                }
            }
        });
    }
}
