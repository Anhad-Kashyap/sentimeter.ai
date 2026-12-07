@props(['variant' => 'info'])

@php
    $classes = match ($variant) {
        'success' => 'border-emerald-200/80 bg-emerald-50/90 text-emerald-800',
        'error' => 'border-rose-200/80 bg-rose-50/90 text-rose-800',
        'warning' => 'border-amber-200/80 bg-amber-50/90 text-amber-900',
        default => 'border-indigo-200/80 bg-indigo-50/90 text-indigo-800',
    };
    $dot = match ($variant) {
        'success' => 'bg-emerald-500',
        'error' => 'bg-rose-500',
        'warning' => 'bg-amber-500',
        default => 'bg-indigo-500',
    };
@endphp

<div {{ $attributes->merge(['class' => 'flex items-start gap-2.5 rounded-xl border px-4 py-3 text-sm shadow-sm backdrop-blur '.$classes]) }}>
    <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full {{ $dot }}"></span>
    <div class="min-w-0 flex-1">{{ $slot }}</div>
</div>
