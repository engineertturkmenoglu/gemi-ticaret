<x-layouts.app :title="__('cases.create_title')">
    <a href="{{ route('operations.show', $draft->operation) }}" class="text-sm text-brand-600 hover:underline">← {{ $draft->operation->reference }}</a>

    @foreach (['title', 'currency', 'amount_detected', 'amount_claimed', 'quantity', 'evidence'] as $key)
        @error($key)<div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>@enderror
    @endforeach

    <x-card :title="__('cases.create_title')" :description="$draft->source ? __('cases.draft.help_'.$draft->source) : __('cases.draft.help_blank')">
        <form method="POST" action="{{ route('cases.store') }}" class="space-y-4">
            @csrf
            <input type="hidden" name="operation" value="{{ $draft->operation->ulid }}">
            @if ($draft->laytimeCalculation)<input type="hidden" name="laytime_calculation" value="{{ $draft->laytimeCalculation->ulid }}">@endif
            @include('cases.partials.form', ['values' => $draft->data])

            @if ($draft->evidence !== [])
                <fieldset>
                    <legend class="text-sm font-medium text-slate-700">{{ __('cases.evidence_title') }}</legend>
                    <ul class="mt-1 space-y-1 text-sm" data-draft-evidence>
                        @foreach ($draft->evidence as $model)
                            <li><label class="flex items-center gap-2"><input type="checkbox" name="evidence[]" value="{{ $model->getMorphClass() }}:{{ $model->getAttribute('ulid') }}" checked class="h-4 w-4 rounded border-slate-300">
                                {{ __('cases.evidence_types.'.$model->getMorphClass()) }} · @include('cases.partials.evidence-label', ['subject' => $model])</label></li>
                        @endforeach
                    </ul>
                </fieldset>
            @endif

            <x-button>{{ __('cases.open') }}</x-button>
        </form>
    </x-card>
</x-layouts.app>
