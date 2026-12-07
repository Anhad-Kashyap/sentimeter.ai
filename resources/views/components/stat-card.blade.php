@props(['label', 'value', 'tone' => 'slate', 'hint' => null])

@php
    $toneClasses = match ($tone) {
        'emerald' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
        'amber' => 'bg-amber-50 text-amber-800 ring-amber-600/20',
        'orange' => 'bg-orange-50 text-orange-800 ring-orange-600/20',
        'rose' => 'bg-rose-50 text-rose-800 ring-rose-600/20',
        default => 'bg-slate-50 text-slate-700 ring-slate-500/20',
    };
    $glow = match ($tone) {
        'emerald' => 'shadow-emerald-600/10',
        'amber' => 'shadow-amber-600/10',
        'orange' => 'shadow-orange-600/10',
        'rose' => 'shadow-rose-600/10',
        default => 'shadow-indigo-600/5',
    };
@endphp

<div {{ $attributes->merge(['class' => "rounded-2xl bg-white/85 p-4 shadow-md {$glow} ring-1 ring-white backdrop-blur transition hover:-translate-y-0.5"]) }}>
    <dt class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">{{ $label }}</dt>
    <dd class="mt-1.5 bg-gradient-to-br from-slate-900 to-slate-600 bg-clip-text text-2xl font-bold tabular-nums text-transparent">{{ $value }}</dd>

    @if ($hint)
        <span class="mt-2 inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium ring-1 ring-inset {{ $toneClasses }}">
            {{ $hint }}
        </span>
    @endif
</div>
