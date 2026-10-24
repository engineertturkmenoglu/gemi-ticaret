{{-- Documents attached to $parent (a HasDocuments model); $documents is the already-loaded list, or one
     cursor page of it on a parent that can hold hundreds. --}}
<x-card :title="__('documents.title')" id="documents">
    @foreach (['file', 'document'] as $field)
        @error($field)
            <p role="alert" class="mb-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800">{{ $message }}</p>
        @enderror
    @endforeach

    @if ($documents->isEmpty())
        <p class="text-sm text-slate-500">{{ __('documents.empty') }}</p>
    @else
        <ul class="divide-y divide-slate-100">
            @foreach ($documents as $document)
                <li class="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0 text-sm">
                        <p class="truncate font-medium text-slate-900">{{ $document->title }}</p>
                        <p class="text-slate-500">
                            {{ $document->document_type->label() }} · {{ Illuminate\Support\Number::fileSize($document->size_bytes) }}
                            · {{ __('documents.uploaded_by', ['name' => $document->uploadedBy?->name ?? __('audit.system_actor'), 'time' => app(App\Domain\Time\Services\DisplayTime::class)->format($document->created_at ?? now())]) }}
                        </p>
                        <p class="truncate font-mono text-xs text-slate-400" title="{{ $document->sha256 }}">{{ __('documents.fingerprint', ['hash' => substr($document->sha256, 0, 16).'…']) }}</p>
                    </div>
                    <div class="flex gap-2">
                        @can('view', $document)
                            <x-button variant="secondary" :href="route('documents.download', $document)">{{ __('documents.download') }}</x-button>
                        @endcan
                        @can('delete', $document)
                            <form method="POST" action="{{ route('documents.destroy', $document) }}" onsubmit="return confirm(@js(__('documents.delete_confirm')))">
                                @csrf
                                @method('DELETE')
                                <x-button variant="secondary">{{ __('documents.delete') }}</x-button>
                            </form>
                        @endcan
                    </div>
                </li>
            @endforeach
        </ul>
        @if ($documents instanceof Illuminate\Contracts\Pagination\CursorPaginator)
            {{ $documents->links(null, ['inline' => true]) }}
        @endif
    @endif

    @can('create', [App\Models\Document::class, $parent])
        <form method="POST" action="{{ route('documents.store') }}" enctype="multipart/form-data" class="mt-4 space-y-3 border-t border-slate-100 pt-4">
            @csrf
            <input type="hidden" name="documentable_type" value="{{ $parent->getMorphClass() }}">
            <input type="hidden" name="documentable" value="{{ $parent->ulid }}">
            <p class="text-sm font-medium text-slate-900">{{ __('documents.upload') }}</p>
            <p class="text-xs text-slate-500">{{ __('documents.upload_help') }}</p>
            <div class="grid gap-3 md:grid-cols-3">
                <div>
                    <label for="document-file" class="block text-sm font-medium text-slate-700">{{ __('documents.fields.file') }}</label>
                    <input id="document-file" name="file" type="file" required class="mt-1 block w-full text-sm file:mr-3 file:min-h-11 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:text-sm">
                </div>
                <x-select id="document-type" name="document_type" :label="__('documents.fields.document_type')" :options="App\Domain\Document\Enums\DocumentType::options()" selected="other" />
                <x-input id="document-title" name="title" :label="__('documents.fields.title')" optional />
            </div>
            <x-button>{{ __('documents.upload') }}</x-button>
        </form>
    @endcan
</x-card>
