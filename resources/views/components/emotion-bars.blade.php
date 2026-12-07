@props(['emotions' => [], 'limit' => 6])

@php
    // Scores are 0-100 and the store keeps every emotion, so the widest bar is
    // the natural 100% reference rather than the largest value present.
    $visible = collect($emotions)->take($limit);
@endphp

<ul {{ $attributes->merge(['class' => 'space-y-2.5']) }}>
    @foreach ($visible as $entry)
        @php
            $emotion = $entry['emotion'];
            $score = (int) $entry['score'];
        @endphp
        <li>
            <div class="flex items-center justify-between text-xs">
                <span class="font-semibold {{ $emotion->textClasses() }}">
                    {{ $emotion->emoji() }} {{ $emotion->label() }}
                </span>
                <span class="tabular-nums text-slate-500">{{ $score }}</span>
            </div>
            <div class="mt-1 h-2 overflow-hidden rounded-full bg-slate-100 ring-1 ring-inset ring-slate-200/60">
                <div class="h-full rounded-full bg-gradient-to-r from-indigo-400 via-violet-500 to-fuchsia-500 transition-all duration-700"
                    style="width: {{ max(2, min(100, $score)) }}%" role="presentation"></div>
            </div>
        </li>
    @endforeach
</ul>
