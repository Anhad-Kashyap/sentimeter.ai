@props(['active' => false])

@php
    $classes = 'whitespace-nowrap rounded-full px-2.5 py-1.5 font-medium transition sm:px-3 '
        . ($active
            ? 'bg-indigo-600 text-white shadow-md shadow-indigo-600/25'
            : 'text-slate-600 hover:bg-white hover:text-slate-900 hover:shadow-sm');
@endphp

<a {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}</a>
