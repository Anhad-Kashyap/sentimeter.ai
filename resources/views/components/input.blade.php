@props(['label', 'name', 'type' => 'text', 'value' => null, 'error' => null, 'hint' => null])

@php
    $base = 'block w-full rounded-xl border-0 bg-white/80 px-3.5 py-2.5 text-sm text-slate-900 shadow-sm ring-1 ring-inset transition placeholder:text-slate-400 focus:bg-white focus:outline-none focus:ring-2 disabled:bg-slate-50 disabled:text-slate-500';
    $classes = $error
        ? $base.' ring-rose-400 focus:ring-rose-500'
        : $base.' ring-slate-200 hover:ring-slate-300 focus:ring-indigo-500';

    $id = $attributes->get('id', 'field-'.\Illuminate\Support\Str::slug($label));
@endphp

<div {{ $attributes->only('class')->merge(['class' => 'space-y-1.5']) }}>
    <label for="{{ $id }}" class="block text-sm font-medium text-slate-700">{{ $label }}</label>

    @if ($type === 'textarea')
        <textarea id="{{ $id }}" name="{{ $name }}" rows="4"
            {{ $attributes->except(['class', 'id', 'name'])->merge(['class' => $classes]) }}>{{ $value }}</textarea>
    @elseif ($type === 'select')
        <select id="{{ $id }}" name="{{ $name }}"
            {{ $attributes->except(['class', 'id', 'name'])->merge(['class' => $classes]) }}>
            {{ $slot }}
        </select>
    @else
        <input id="{{ $id }}" type="{{ $type }}" name="{{ $name }}" value="{{ $value }}"
            @if ($type === 'email') autocomplete="email" @endif
            {{ $attributes->except(['class', 'id', 'name', 'type', 'value'])->merge(['class' => $classes]) }}>
    @endif

    @if ($hint)
        <p class="text-xs text-slate-500">{{ $hint }}</p>
    @endif

    @error($error ?? $name)
        <p class="text-xs font-medium text-rose-600">{{ $message }}</p>
    @enderror
</div>