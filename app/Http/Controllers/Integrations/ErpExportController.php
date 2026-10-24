<?php

declare(strict_types=1);

namespace App\Http\Controllers\Integrations;

use App\Domain\Integrations\Actions\DeliverErpExport;
use App\Domain\Integrations\Actions\PrepareErpExport;
use App\Domain\Integrations\Enums\ErpExportKind;
use App\Domain\Integrations\Exceptions\IntegrationUnavailable;
use App\Domain\Integrations\Exceptions\NothingToExport;
use App\Http\Controllers\Controller;
use App\Models\ErpExport;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ErpExportController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', ErpExport::class);

        return view('integrations.erp', [
            'exports' => ErpExport::query()->with('createdBy:id,name')->latest('id')->cursorPaginate(25),
            'kinds' => ErpExportKind::options(),
            'endpointConfigured' => trim((string) config('cargoflow.integrations.erp_endpoint', '')) !== '',
            'signingConfigured' => trim((string) config('cargoflow.integrations.erp_secret', '')) !== '',
            'today' => CarbonImmutable::now('UTC')->toDateString(),
        ]);
    }

    public function store(Request $request, PrepareErpExport $prepare): RedirectResponse
    {
        Gate::authorize('create', ErpExport::class);
        $user = Auth::user();
        abort_unless($user !== null, 403);

        $input = $request->validate([
            'kind' => ['required', Rule::enum(ErpExportKind::class)],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        try {
            $export = $prepare($user, ErpExportKind::from($input['kind']),
                CarbonImmutable::parse($input['from'], 'UTC'), CarbonImmutable::parse($input['to'], 'UTC'));
        } catch (NothingToExport $empty) {
            return back()->withErrors(['kind' => __($empty->translationKey)]);
        }

        return back()->with('status', __('integrations.erp.prepared', ['count' => $export->item_count, 'checksum' => $export->shortChecksum()]));
    }

    public function download(ErpExport $export): StreamedResponse
    {
        Gate::authorize('view', $export);
        abort_unless(Storage::disk('exports')->exists($export->storage_path), 404);

        return Storage::disk('exports')->download($export->storage_path, $export->ulid.'.json', [
            'X-Cargoflow-Signature' => $export->signature,
            'X-Cargoflow-Checksum' => $export->checksum,
        ]);
    }

    public function deliver(ErpExport $export, DeliverErpExport $deliver): RedirectResponse
    {
        Gate::authorize('create', ErpExport::class);

        try {
            $deliver($export, Auth::user());
        } catch (IntegrationUnavailable $failure) {
            return back()->withErrors(['delivery' => __($failure->reasonKey, ['detail' => (string) $failure->detail])]);
        }

        return back()->with('status', __('integrations.erp.delivered'));
    }
}
