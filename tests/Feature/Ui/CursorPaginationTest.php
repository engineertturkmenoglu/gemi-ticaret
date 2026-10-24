<?php

declare(strict_types=1);

namespace Tests\Feature\Ui;

use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Operation\Enums\OperationStatus;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Operation;
use App\Models\Port;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceCommoditiesSeeder;
use Database\Seeders\ReferencePortsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Lists are walked by cursor. The operations list is the hard case: it sorts on a column that may be
 * empty, so the cursor runs on the stored sort key — and the order must come out exactly as before,
 * soonest ETA first and operations without an ETA last, forwards and back.
 */
final class CursorPaginationTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-17 12:00:00', 'UTC'));
        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class]);
        $this->atlas = Company::factory()->create();

        $this->tenant()->runForCompany($this->atlas, function (): void {
            $commodity = Commodity::query()->withoutGlobalScopes()->where('name', 'Steam coal')->sole()->id;
            $load = Port::query()->withoutGlobalScopes()->where('unlocode', 'ITTAR')->sole()->id;
            $discharge = Port::query()->withoutGlobalScopes()->where('unlocode', 'TRISK')->sole()->id;

            // Created latest-ETA first, so the id order and the ETA order disagree.
            foreach (range(20, 1) as $n) {
                $this->operation(sprintf('OP-ETA-%02d', $n), $commodity, $load, $discharge, CarbonImmutable::parse('2026-10-01 09:00', 'UTC')->addDays($n));
            }
            foreach (range(1, 10) as $n) {
                $this->operation(sprintf('OP-NOETA-%02d', $n), $commodity, $load, $discharge, null);
            }
        });
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    #[Test]
    public function the_operations_list_walks_forwards_and_back_in_eta_order_with_undated_operations_last(): void
    {
        $owner = $this->memberWithRole($this->atlas, SystemRole::Owner);
        $etaOrder = array_map(fn (int $n) => sprintf('OP-ETA-%02d', $n), range(1, 20));
        // Without an ETA the newest comes first.
        $undated = array_map(fn (int $n) => sprintf('OP-NOETA-%02d', $n), range(10, 1));

        $first = $this->actingAs($owner)->get('/operations')->assertOk()
            ->assertSee('data-cursor-pagination', false)
            ->assertSeeInOrder([...$etaOrder, ...array_slice($undated, 0, 5)]);
        foreach (array_slice($undated, 5) as $reference) {
            $first->assertDontSee($reference);
        }

        $next = $this->linkFrom($first->getContent() ?: '', 'next');
        $second = $this->actingAs($owner)->get($next)->assertOk()->assertSeeInOrder(array_slice($undated, 5));
        foreach ([...$etaOrder, ...array_slice($undated, 0, 5)] as $reference) {
            $second->assertDontSee($reference);
        }
        $this->assertNull($this->linkFrom($second->getContent() ?: '', 'next', required: false), 'the last page offers no next page');

        $back = $this->linkFrom($second->getContent() ?: '', 'prev');
        $this->actingAs($owner)->get($back)->assertOk()->assertSeeInOrder([...$etaOrder, ...array_slice($undated, 0, 5)]);
    }

    private function operation(string $reference, int $commodity, int $load, int $discharge, ?CarbonImmutable $eta): void
    {
        $operation = new Operation(['commodity_id' => $commodity, 'load_port_id' => $load, 'discharge_port_id' => $discharge]);
        $operation->forceFill(['reference' => $reference, 'status' => OperationStatus::Nominated, 'status_changed_at' => now(), 'eta_discharge' => $eta])->save();
    }

    private function linkFrom(string $html, string $rel, bool $required = true): ?string
    {
        if (preg_match('/href="([^"]+)" rel="'.$rel.'"/', $html, $match) !== 1) {
            $this->assertFalse($required, "no {$rel} link on the page");

            return null;
        }

        return (string) parse_url(html_entity_decode($match[1]), PHP_URL_PATH).'?'.parse_url(html_entity_decode($match[1]), PHP_URL_QUERY);
    }
}
