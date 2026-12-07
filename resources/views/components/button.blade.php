@props(['type' => 'submit', 'variant' => 'primary'])

@php
    $classes = match ($variant) {
        'secondary' => 'rounded-xl bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 hover:bg-slate-50 hover:ring-indigo-300 active:scale-[0.98] disabled:opacity-60',
        'danger' => 'btn-shine rounded-xl bg-gradient-to-b from-rose-500 to-rose-600 px-4 py-2 text-sm font-semibold text-white shadow-md shadow-rose-600/20 hover:brightness-110 active:scale-[0.98] disabled:opacity-60',
        'ghost' => 'rounded-xl px-3 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-100 hover:text-slate-900 active:scale-[0.98] disabled:opacity-60',
        default => 'btn-shine rounded-xl bg-gradient-to-b from-indigo-500 to-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-md shadow-indigo-600/25 transition hover:brightness-110 active:scale-[0.98] disabled:opacity-60',
    };
@endphp

<button type="{{ $type }}"
    {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}</button>
