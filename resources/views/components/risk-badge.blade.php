@props(['level'])

@php
    $classes = 'inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-bold shadow-sm ring-1 ring-inset '
        . $level->badgeClasses();
    $pulse = $level->needsHumanAttention() ? 'animate-pulse' : '';
@endphp

<span {{ $attributes->merge(['class' => $classes]) }}>
    <span class="h-1.5 w-1.5 rounded-full bg-current {{ $pulse }}"></span>{{ $level->label() }} risk
</span>
