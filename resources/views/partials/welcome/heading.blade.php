{{-- One way to open every section of the welcome page: eyebrow, title, one sentence — centred unless told otherwise. --}}
<div @class(['max-w-2xl', 'mx-auto text-center' => ($align ?? 'center') === 'center']) data-reveal>
    <p @class(['eyebrow inline-flex items-center gap-2', 'justify-center' => ($align ?? 'center') === 'center', $eyebrowClass ?? ''])>
        <span class="h-px w-6 bg-current opacity-50" aria-hidden="true"></span>{{ $eyebrow }}<span class="h-px w-6 bg-current opacity-50" aria-hidden="true"></span>
    </p>
    <h2 @class(['mt-3 text-3xl font-semibold tracking-tight sm:text-4xl', $titleClass ?? 'text-slate-900'])>{{ $title }}</h2>
    @isset($lede)
        <p @class(['mt-4 text-lg leading-relaxed', $ledeClass ?? 'text-slate-600'])>{{ $lede }}</p>
    @endisset
</div>
