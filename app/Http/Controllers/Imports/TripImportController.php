<?php

declare(strict_types=1);

namespace App\Http\Controllers\Imports;

use App\Domain\Import\Actions\QueueTripImport;
use App\Domain\Import\Actions\StartTripImport;
use App\Domain\Import\Actions\ValidateTripImport;
use App\Domain\Import\Enums\ImportRowStatus;
use App\Domain\Import\Enums\TripImportField;
use App\Domain\Import\Exceptions\ImportRejected;
use App\Domain\Import\Services\CellParser;
use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Operation\Services\OperationVesselRegistry;
use App\Http\Controllers\Controller;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\Operation;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class TripImportController extends Controller
{
    public function create(Operation $operation): View
    {
        Gate::authorize('create', [ImportBatch::class, $operation]);

        return view('imports.create', [
            'operation' => $operation,
            'batches' => ImportBatch::query()->where('operation_id', $operation->id)->with('createdBy:id,name')->latest('id')->cursorPaginate(20),
        ]);
    }

    public function store(Request $request, Operation $operation, StartTripImport $start): RedirectResponse
    {
        Gate::authorize('create', [ImportBatch::class, $operation]);
        $request->validate(['file' => ['required', 'file', 'max:25600']]);

        try {
            $batch = $start($this->actor($request), $operation->loadMissing('dischargePort'), $request->file('file'));
        } catch (ImportRejected $e) {
            return back()->withErrors([$e->field => __($e->translationKey, $e->replace)]);
        }

        return redirect()->route('trip-imports.show', $batch);
    }

    public function show(Request $request, ImportBatch $batch, OperationVesselRegistry $vessels): View
    {
        Gate::authorize('view', $batch);

        $status = ImportRowStatus::tryFrom($request->string('rows')->toString());

        return view('imports.show', [
            'batch' => $batch->loadMissing(['operation.dischargePort', 'document', 'createdBy:id,name']),
            'fields' => TripImportField::cases(),
            'units' => UnitOfMeasure::options(Dimension::Mass),
            'dateFormats' => CellParser::DATE_FORMATS,
            'rowFilter' => $status,
            'vessels' => $vessels->options($batch->operation),
            'rows' => $batch->rows()->when($status, fn ($q, ImportRowStatus $s) => $q->where('status', $s))->orderBy('row_number')->cursorPaginate(50)->withQueryString(),
        ]);
    }

    public function validateMapping(Request $request, ImportBatch $batch, ValidateTripImport $validate): RedirectResponse
    {
        Gate::authorize('view', $batch);

        $input = $request->validate([
            'mapping' => ['required', 'array'],
            'mapping.*' => ['nullable', 'integer', 'min:0'],
            'unit' => ['required', Rule::in(array_map(fn (UnitOfMeasure $u) => $u->value, UnitOfMeasure::forDimension(Dimension::Mass)))],
            'date_format' => ['required', Rule::in(array_keys(CellParser::DATE_FORMATS))],
            'decimal_separator' => ['required', Rule::in(['.', ','])],
            'vessel' => ['nullable', 'ulid'],
        ]);

        try {
            $validate($batch, $input['mapping'], UnitOfMeasure::from($input['unit']), $input['date_format'], $input['decimal_separator'], $input['vessel'] ?? null);
        } catch (ImportRejected $e) {
            return back()->withInput()->withErrors([$e->field => __($e->translationKey, $e->replace)]);
        }

        return redirect()->route('trip-imports.show', $batch)->with('status', __('imports.flash.validated'));
    }

    public function commit(Request $request, ImportBatch $batch, QueueTripImport $queue): RedirectResponse
    {
        Gate::authorize('view', $batch);

        try {
            $queue($this->actor($request), $batch);
        } catch (ImportRejected $e) {
            return back()->withErrors([$e->field => __($e->translationKey, $e->replace)]);
        }

        return redirect()->route('trip-imports.show', $batch)->with('status', __('imports.flash.queued'));
    }

    public function errors(ImportBatch $batch): StreamedResponse
    {
        Gate::authorize('view', $batch);

        $name = 'import-errors-'.$batch->ulid.'.csv';

        return response()->streamDownload(function () use ($batch): void {
            $out = fopen('php://output', 'wb');
            if ($out === false) {
                return;
            }
            fwrite($out, "\u{FEFF}");
            fputcsv($out, [__('imports.report.row'), __('imports.report.status'), __('imports.report.problems'), __('imports.fields.vehicle'), __('imports.fields.port_measured_at')], escape: '');
            $batch->rows()->whereIn('status', [ImportRowStatus::Invalid, ImportRowStatus::Duplicate, ImportRowStatus::Failed])->orderBy('row_number')
                ->chunk(500, function ($rows) use ($out): void {
                    /** @var ImportRow $row */
                    foreach ($rows as $row) {
                        fputcsv($out, array_map($this->safeCell(...), [
                            (string) $row->row_number,
                            $row->status->label(),
                            implode(' | ', [...($row->errors ?? []), ...($row->warnings ?? [])]),
                            (string) ($row->data['vehicle'] ?? ''),
                            (string) ($row->data['port_measured_at'] ?? ''),
                        ]), escape: '');
                    }
                });
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Neutralises spreadsheet formula injection in values that came from the uploaded file.
     */
    private function safeCell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }

    private function actor(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
