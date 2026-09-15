<?php

declare(strict_types=1);

namespace App\Http\Controllers\MasterData;

use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Http\Controllers\Controller;
use App\Models\Counterparty;
use App\Models\CounterpartyTypeAssignment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Autocomplete and export: the two classic cross-tenant leak paths, both tenant-scoped and bounded.
 */
final class CounterpartyLookupController extends Controller
{
    public function search(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Counterparty::class);

        $validated = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:100'],
            'type' => ['nullable', Rule::enum(CounterpartyType::class)],
        ]);

        $results = Counterparty::query()
            ->active()
            ->with('typeAssignments')
            ->search($validated['q'])
            ->when($validated['type'] ?? null, fn ($q, string $type) => $q->ofType(CounterpartyType::from($type)))
            ->orderBy('name')
            ->limit(20)
            ->get();

        return response()->json([
            'data' => $results->map(fn (Counterparty $c): array => [
                'id' => $c->ulid,
                'name' => $c->name,
                'types' => array_map(fn (CounterpartyType $t): string => $t->value, $c->types()),
            ])->values(),
        ]);
    }

    public function export(): StreamedResponse
    {
        Gate::authorize('export', Counterparty::class);

        $filename = 'counterparties-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function (): void {
            $out = fopen('php://output', 'wb');
            if ($out === false) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['id', 'name', 'legal_name', 'types', 'country', 'tax_number', 'email', 'phone', 'archived'], escape: '');

            Counterparty::query()->with('typeAssignments')->orderBy('id')->chunkById(500, function ($chunk) use ($out): void {
                foreach ($chunk as $counterparty) {
                    fputcsv($out, [
                        $counterparty->ulid,
                        $this->safe($counterparty->name),
                        $this->safe($counterparty->legal_name),
                        implode('|', $counterparty->typeAssignments->map(fn (CounterpartyTypeAssignment $t): string => $t->type->value)->all()),
                        $counterparty->country_code,
                        $this->safe($counterparty->tax_number),
                        $this->safe($counterparty->email),
                        $this->safe($counterparty->phone),
                        $counterparty->isArchived() ? 'yes' : 'no',
                    ], escape: '');
                }
            });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Neutralizes spreadsheet formula injection (=, +, -, @ at the start of a cell).
     */
    private function safe(?string $value): ?string
    {
        return $value !== null && preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
