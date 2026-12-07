@extends('layouts.app')

@section('title', 'Review queue · '.config('sentimeter.name'))

@section('content')
    <div class="mx-auto max-w-7xl px-4 py-8 sm:px-6">
        <div class="flex items-center gap-3">
            <div class="flex h-12 w-12 items-center justify-center rounded-2xl bg-gradient-to-br from-indigo-600 to-fuchsia-600 text-xl shadow-lg shadow-indigo-600/25">🛡</div>
            <div>
                <h1 class="text-2xl font-extrabold tracking-tight text-slate-900">Review queue</h1>
                <p class="mt-0.5 text-sm text-slate-500">
                    Every analysed chat, highest risk first. Acknowledge a report once a human has acted on it.
                </p>
            </div>
        </div>

        <dl class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
            <x-stat-card label="Students" :value="$stats['students']" />
            <x-stat-card label="Chats" :value="$stats['conversations']" />
            <x-stat-card label="Reports" :value="$stats['reports']" />
            <x-stat-card label="Awaiting review" :value="$stats['awaiting_review']"
                :tone="$stats['awaiting_review'] > 0 ? 'amber' : 'slate'" />
            <x-stat-card label="High or critical" :value="$stats['high_risk']"
                :tone="$stats['high_risk'] > 0 ? 'orange' : 'slate'" />
            <x-stat-card label="Critical" :value="$stats['critical']"
                :tone="$stats['critical'] > 0 ? 'rose' : 'slate'" />
        </dl>

        <div class="mt-8 grid gap-6 lg:grid-cols-3">
            <section class="lg:col-span-2">
                <form method="GET" class="flex flex-wrap items-end gap-3 rounded-2xl bg-white/85 p-4 shadow-md shadow-indigo-600/5 ring-1 ring-white backdrop-blur">
                    <div class="min-w-[9rem] flex-1">
                        <label for="filter-risk" class="block text-xs font-medium text-slate-600">Risk level</label>
                        <select id="filter-risk" name="risk"
                            class="mt-1 w-full rounded-lg border-0 px-2.5 py-1.5 text-sm shadow-sm ring-1 ring-inset ring-slate-300 focus:ring-2 focus:ring-indigo-600">
                            <option value="">Any</option>
                            @foreach ($riskLevels as $level)
                                <option value="{{ $level->value }}" @selected($filters['risk'] === $level->value)>
                                    {{ $level->label() }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="min-w-[9rem] flex-1">
                        <label for="filter-class" class="block text-xs font-medium text-slate-600">Year</label>
                        <select id="filter-class" name="class"
                            class="mt-1 w-full rounded-lg border-0 px-2.5 py-1.5 text-sm shadow-sm ring-1 ring-inset ring-slate-300 focus:ring-2 focus:ring-indigo-600">
                            <option value="">Any</option>
                            @foreach ($classes as $grade)
                                <option value="{{ $grade }}" @selected($filters['class'] === $grade)>{{ $grade }}</option>
                            @endforeach
                        </select>
                    </div>

                    <label class="flex items-center gap-1.5 pb-1.5 text-sm text-slate-600">
                        <input type="checkbox" name="unacknowledged" value="1"
                            @checked($filters['unacknowledged'])
                            class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-600">
                        Not yet reviewed
                    </label>

                    <x-button type="submit" variant="secondary">Filter</x-button>
                </form>

                <ul class="mt-4 space-y-3">
                    @forelse ($analyses as $analysis)
                        <li class="card-lift rounded-2xl bg-white/85 p-4 shadow-md shadow-indigo-600/5 ring-1 ring-white backdrop-blur">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <a href="{{ route('teacher.students.show', $analysis->user) }}"
                                            class="text-sm font-bold text-slate-800 hover:text-indigo-600">
                                            {{ $analysis->user->name }}
                                        </a>

                                        @if ($analysis->user->classLabel())
                                            <span class="text-xs text-slate-500">{{ $analysis->user->classLabel() }}</span>
                                        @endif

                                        @if ($analysis->isAcknowledged())
                                            <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-medium text-emerald-700 ring-1 ring-inset ring-emerald-600/20">
                                                Reviewed
                                            </span>
                                        @endif

                                        @unless ($analysis->wasReported())
                                            <span class="rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-medium text-amber-800 ring-1 ring-inset ring-amber-600/20">
                                                Email pending
                                            </span>
                                        @endunless
                                    </div>

                                    <p class="mt-1.5 text-xs text-slate-500">
                                        {{ $analysis->conversation->title }} ·
                                        {{ $analysis->analyzed_at?->diffForHumans() ?? 'just now' }} ·
                                        score {{ $analysis->bully_score }}/100
                                    </p>

                                    <p class="mt-2 text-sm leading-relaxed text-slate-600">{{ $analysis->summary }}</p>

                                    <x-category-chips :categories="$analysis->bullyCategoryList()" class="mt-2.5" />
                                </div>

                                <div class="flex shrink-0 flex-col items-end gap-2">
                                    <x-risk-badge :level="$analysis->risk_level" />

                                    <a href="{{ route('teacher.analyses.show', $analysis) }}"
                                        class="text-xs font-semibold text-indigo-600 hover:text-indigo-500">
                                        Open report →
                                    </a>
                                </div>
                            </div>
                        </li>
                    @empty
                        <li class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center">
                            <p class="text-sm font-medium text-slate-700">No reports match these filters.</p>
                        </li>
                    @endforelse
                </ul>

                <div class="mt-5">{{ $analyses->links() }}</div>
            </section>

            <aside>
                <div class="rounded-2xl bg-white/85 p-5 shadow-md shadow-indigo-600/5 ring-1 ring-white backdrop-blur">
                    <h2 class="text-sm font-bold text-slate-800">Emotion spread across all reports</h2>
                    <p class="mt-1 text-xs text-slate-500">
                        Averages only include chats where the emotion scored 25 or higher.
                    </p>

                    <x-emotion-bars :emotions="$emotionBreakdown->map(fn ($entry) => ['emotion' => $entry['emotion'], 'score' => $entry['total'] > 0 ? min(100, (int) round($entry['total'] / max(1, $stats['reports']))) : 0])->values()->all()" class="mt-4" />
                </div>
            </aside>
        </div>
    </div>
@endsection