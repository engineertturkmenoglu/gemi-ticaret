<?php

declare(strict_types=1);

namespace App\Http\Controllers\Integrations;

use App\Domain\Document\Enums\DocumentType;
use App\Domain\Integrations\Actions\ReceiveInboundMail;
use App\Domain\Integrations\Enums\InboundStatus;
use App\Domain\Integrations\Services\InboundAddress;
use App\Http\Controllers\Controller;
use App\Models\InboundMessage;
use App\Models\Operation;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * The inbound e-mail webhook and the queue of what arrived. The webhook authenticates the mail provider with a
 * shared secret and nothing else: it is the one door into this system that no user opens.
 */
final class InboundMailController extends Controller
{
    /**
     * Called by the mail provider, never by a browser.
     */
    public function webhook(Request $request, ReceiveInboundMail $receive, InboundAddress $addresses): JsonResponse
    {
        $secret = trim((string) config('cargoflow.integrations.inbound_secret'));
        if ($secret === '' || ! hash_equals($secret, (string) $request->header('X-Cargoflow-Secret'))) {
            // With no secret configured this door stays shut, which is the safe default.
            return response()->json(['error' => 'unauthorised'], 401);
        }

        $input = $request->validate([
            'to' => ['required', 'string', 'max:255'],
            'from' => ['required', 'email', 'max:255'],
            'from_name' => ['nullable', 'string', 'max:190'],
            'subject' => ['nullable', 'string', 'max:255'],
            'text' => ['nullable', 'string', 'max:100000'],
            'message_id' => ['nullable', 'string', 'max:190'],
            'received_at' => ['nullable', 'date'],
            'attachments' => ['nullable', 'array', 'max:20'],
            'attachments.*' => ['file', 'max:'.(int) (((int) config('cargoflow.integrations.inbound_max_attachment_bytes', 26214400)) / 1024)],
        ]);

        $company = $addresses->companyFor($input['to']);
        if ($company === null) {
            // An address nobody owns is not an error the sender should learn anything from.
            return response()->json(['status' => 'ignored'], 202);
        }

        /** @var list<UploadedFile> $attachments */
        $attachments = array_values($request->file('attachments', []));
        $message = $receive(
            $company, $input['from'], $input['from_name'] ?? null, $input['subject'] ?? null, $input['text'] ?? null,
            $attachments, $input['message_id'] ?? null,
            isset($input['received_at']) ? CarbonImmutable::parse($input['received_at'])->setTimezone('UTC') : null,
        );

        return response()->json(['status' => $message->status->value, 'operation' => $message->operation?->reference], 202);
    }

    public function index(Request $request, InboundAddress $addresses, TenantContext $tenant): View
    {
        Gate::authorize('viewAny', InboundMessage::class);

        $status = InboundStatus::tryFrom((string) $request->query('status', 'pending')) ?? InboundStatus::Pending;

        return view('integrations.inbound', [
            'inboundAddress' => $addresses->for($tenant->requireCompany()),
            'messages' => InboundMessage::query()->where('status', $status)
                ->with(['attachments.document:id,ulid', 'operation:id,ulid,reference', 'handledBy:id,name'])
                ->latest('received_at')->orderByDesc('id')->cursorPaginate(25)->withQueryString(),
            'status' => $status,
            'operations' => Operation::query()->open()->orderByDesc('id')->limit(200)
                ->get(['id', 'ulid', 'reference', 'title'])
                ->mapWithKeys(fn (Operation $o) => [$o->ulid => $o->reference.($o->title !== null ? ' · '.$o->title : '')])->all(),
            'types' => DocumentType::options(),
        ]);
    }

    public function file(Request $request, InboundMessage $message, ReceiveInboundMail $receive): RedirectResponse
    {
        Gate::authorize('file', $message);
        $user = Auth::user();
        abort_unless($user !== null, 403);

        $input = $request->validate([
            'operation' => ['required', 'ulid'],
            'document_type' => ['required', Rule::enum(DocumentType::class)],
        ]);
        $operation = Operation::query()->where('ulid', $input['operation'])->firstOrFail();

        foreach ($message->loadMissing('attachments')->attachments as $attachment) {
            if ($attachment->status->isOpen()) {
                $receive->file($attachment, $operation, DocumentType::from($input['document_type']));
            }
        }
        $message->forceFill([
            'status' => InboundStatus::Filed,
            'operation_id' => $operation->id,
            'handled_by_user_id' => $user->id,
            'handled_at' => CarbonImmutable::now('UTC'),
        ])->save();

        return back()->with('status', __('integrations.inbound.filed', ['reference' => $operation->reference]));
    }

    public function discard(Request $request, InboundMessage $message): RedirectResponse
    {
        Gate::authorize('file', $message);
        $user = Auth::user();
        abort_unless($user !== null, 403);

        $input = $request->validate(['note' => ['nullable', 'string', 'max:255']]);
        foreach ($message->loadMissing('attachments')->attachments as $attachment) {
            if ($attachment->status->isOpen()) {
                $attachment->forceFill(['status' => InboundStatus::Discarded])->save();
            }
        }
        $message->forceFill([
            'status' => InboundStatus::Discarded,
            'note' => $input['note'] ?? null,
            'handled_by_user_id' => $user->id,
            'handled_at' => CarbonImmutable::now('UTC'),
        ])->save();

        return back()->with('status', __('integrations.inbound.discarded'));
    }
}
