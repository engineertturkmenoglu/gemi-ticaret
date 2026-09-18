<?php

declare(strict_types=1);

namespace App\Http\Controllers\Sof;

use App\Domain\Intelligence\DTOs\AiAttachment;
use App\Domain\Intelligence\Enums\AiPurpose;
use App\Domain\Intelligence\Enums\ProposalStatus;
use App\Domain\Intelligence\Services\AiGateway;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Sof\Actions\RecordSofEvent;
use App\Domain\Sof\Actions\RemoveSofEvent;
use App\Domain\Sof\Actions\ReviseSofEvent;
use App\Domain\Sof\Enums\PortSide;
use App\Domain\Sof\Exceptions\InvalidSofEvent;
use App\Domain\Sof\Services\SofChronology;
use App\Domain\Sof\Services\SofRules;
use App\Http\Controllers\Controller;
use App\Http\Requests\Sof\SofEventRequest;
use App\Models\AiProposal;
use App\Models\Document;
use App\Models\Operation;
use App\Models\SofEvent;
use App\Models\SofEventType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class SofEventController extends Controller
{
    public function index(Request $request, Operation $operation, SofChronology $chronology): View
    {
        Gate::authorize('viewAny', [SofEvent::class, $operation]);

        $side = PortSide::tryFrom((string) $request->query('side')) ?? PortSide::Discharge;
        $port = $operation->portFor($side);
        $zone = $port->zone();

        $events = $operation->sofEvents()
            ->with(['type', 'sourceDocument:id,ulid,title', 'recordedBy:id,name', 'revisions' => fn ($q) => $q->with('changedBy:id,name')->orderByDesc('changed_at')])
            ->orderBy('occurred_at')->orderBy('id')
            ->get();

        $sideEvents = $events->where('port_side', $side)->values();

        return view('sof.index', [
            'operation' => $operation,
            'side' => $side,
            'port' => $port,
            'zone' => $zone,
            'days' => $sideEvents->groupBy(fn (SofEvent $e) => $e->occurred_at->setTimezone($zone)->format('Y-m-d')),
            'counts' => [PortSide::Load->value => $events->where('port_side', PortSide::Load)->count(), PortSide::Discharge->value => $events->where('port_side', PortSide::Discharge)->count()],
            'warnings' => $chronology->warnings($sideEvents, $side),
            'types' => SofEventType::query()->usable()->get(),
            'confidenceOptions' => collect(SofRules::manualConfidence())->mapWithKeys(fn (DataConfidence $c) => [$c->value => $c->label()])->all(),
            'documents' => $operation->documents()->latest('id')->limit(100)->get(['id', 'ulid', 'title'])->pluck('title', 'ulid')->all(),
            'nowLocal' => CarbonImmutable::now($zone)->format('Y-m-d\TH:i'),
            'removed' => $operation->sofEvents()->onlyTrashed()->with('type')->where('port_side', $side)->orderBy('occurred_at')->get(),
            'aiEnabled' => app(AiGateway::class)->isEnabled(),
            'openProposal' => AiProposal::query()->where('subject_type', $operation->getMorphClass())->where('subject_id', $operation->id)
                ->where('purpose', AiPurpose::ExtractSof)->where('status', ProposalStatus::Pending)->with('fields')->latest('id')->first(),
            'readableDocuments' => $operation->documents()->latest('id')->limit(100)->get()
                ->filter(fn (Document $document) => AiAttachment::supports($document->mime_type))
                ->mapWithKeys(fn (Document $document) => [$document->ulid => $document->title])->all(),
        ]);
    }

    public function store(SofEventRequest $request, Operation $operation, RecordSofEvent $record): RedirectResponse
    {
        try {
            $record($this->actor($request), $operation, $request->toData());
        } catch (InvalidSofEvent $e) {
            return back()->withInput()->withErrors([$e->field => __($e->translationKey)]);
        }

        return redirect()->route('operations.sof.index', [$operation, 'side' => $request->input('port_side')])->with('status', __('sof.flash.recorded'));
    }

    public function update(SofEventRequest $request, SofEvent $event, ReviseSofEvent $revise): RedirectResponse
    {
        try {
            $revise($this->actor($request), $event, $request->toData(), (string) $request->input('reason'));
        } catch (InvalidSofEvent $e) {
            return back()->withErrors([$e->field => __($e->translationKey)]);
        }

        return redirect()->route('operations.sof.index', [$event->operation, 'side' => $event->port_side->value])->with('status', __('sof.flash.revised'));
    }

    public function destroy(Request $request, SofEvent $event, RemoveSofEvent $remove): RedirectResponse
    {
        Gate::authorize('update', $event);
        $validated = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:2000']]);

        try {
            $remove($this->actor($request), $event, $validated['reason']);
        } catch (InvalidSofEvent $e) {
            return back()->withErrors([$e->field => __($e->translationKey)]);
        }

        return redirect()->route('operations.sof.index', [$event->operation, 'side' => $event->port_side->value])->with('status', __('sof.flash.removed'));
    }

    private function actor(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
