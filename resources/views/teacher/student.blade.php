@extends('layouts.app')

@section('title', $student->name.' · Student wellbeing')

@section('content')
    <div class="mx-auto max-w-6xl px-4 py-8 sm:px-6">
        <a href="{{ route('teacher.dashboard') }}"
            class="text-xs font-medium text-indigo-600 hover:text-indigo-500">← Review queue</a>

        <div class="mt-2 flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-2xl font-extrabold tracking-tight text-slate-900">{{ $student->name }}</h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $student->classLabel() ?: 'Year not recorded' }}
                    @if ($student->school_name) · {{ $student->school_name }} @endif
                </p>
            </div>

            <x-risk-badge :level="$summary['risk_level']" />
        </div>

        @if (auth()->user()->isAdmin())
            <form method="POST" action="{{ route('admin.users.destroy', $student) }}" class="mt-4"
                onsubmit="return confirm('Delete {{ $student->name }} and all of their chats? This cannot be undone.');">
                @csrf
                @method('DELETE')
                <button type="submit"
                    class="rounded-lg bg-white px-3 py-2 text-sm font-semibold text-rose-700 shadow-sm ring-1 ring-inset ring-rose-300 hover:bg-rose-50">
                    Delete user and all chats
                </button>
            </form>
        @endif

        <dl class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
            <x-stat-card label="Chats analysed" :value="$summary['chat_count']" />
            <x-stat-card label="Highest risk score" :value="$summary['highest_risk'].'/100'"
                :tone="$summary['highest_risk'] >= 60 ? 'orange' : ($summary['highest_risk'] >= 30 ? 'amber' : 'slate')" />
            <x-stat-card label="Bullying flagged" :value="$summary['bullying_flags']"
                :tone="$summary['bullying_flags'] > 0 ? 'rose' : 'slate'" />
            <x-stat-card label="Last report"
                :value="$summary['last_report_at']?->diffForHumans() ?? 'None'" />
        </dl>

        <div class="mt-8 grid gap-6 lg:grid-cols-3">
            <section class="lg:col-span-2">
                <h2 class="text-sm font-bold text-slate-800">Chat history</h2>

                <ul class="mt-3 space-y-3">
                    @forelse ($analyses as $analysis)
                        <li class="rounded-2xl bg-white/85 p-4 shadow-md shadow-indigo-600/5 ring-1 ring-white backdrop-blur">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-semibold text-slate-800">
                                        {{ $analysis->conversation->title }}
                                    </p>
                                    <p class="mt-1 text-xs text-slate-500">
                                        {{ $analysis->analyzed_at?->diffForHumans() ?? 'just now' }} ·
                                        score {{ $analysis->bully_score }}/100
                                    </p>
                                    <p class="mt-2 text-sm leading-relaxed text-slate-600">{{ $analysis->summary }}</p>

                                    <x-category-chips :categories="$analysis->bullyCategoryList()" class="mt-2.5" />
                                </div>

                                <div class="flex shrink-0 flex-col items-end gap-2">
                                    <x-risk-badge :level="$analysis->risk_level" />
                                    <a href="{{ route('teacher.analyses.show', $analysis) }}"
                                        class="text-xs font-semibold text-indigo-600 hover:text-indigo-500">Open →</a>
                                </div>
                            </div>
                        </li>
                    @empty
                        <li class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center">
                            <p class="text-sm font-medium text-slate-700">No analysed chats for this student yet.</p>
                        </li>
                    @endforelse
                </ul>

                <div class="mt-5">{{ $analyses->links() }}</div>
            </section>

            <aside class="space-y-6">
                @if ($summary['top_emotions']->isNotEmpty())
                    <div class="rounded-2xl bg-white/85 p-5 shadow-md shadow-indigo-600/5 ring-1 ring-white backdrop-blur">
                        <h2 class="text-sm font-bold text-slate-800">Recurring emotions</h2>
                        <p class="mt-1 text-xs text-slate-500">Summed across every analysed chat.</p>

                        <x-emotion-bars :emotions="$summary['top_emotions']->map(fn ($entry) => ['emotion' => $entry['emotion'], 'score' => min(100, $entry['total'])])->all()" class="mt-3" />
                    </div>
                @endif

                @if ($summary['trend']->isNotEmpty())
                    <div class="rounded-2xl bg-white/85 p-5 shadow-md shadow-indigo-600/5 ring-1 ring-white backdrop-blur">
                        <h2 class="text-sm font-bold text-slate-800">Recent trend</h2>
                        <p class="mt-1 text-xs text-slate-500">Bullying score across the last chats, oldest first.</p>

                        <div class="mt-3 flex h-20 items-end gap-1.5">
                            @foreach ($summary['trend'] as $score)
                                <div class="flex-1 rounded-t bg-indigo-400/80"
                                    style="height: {{ max(6, $score) }}%" title="Score {{ $score }}/100"></div>
                            @endforeach
                        </div>

                        <p class="mt-2 text-xs text-slate-500">
                            Values: {{ $summary['trend']->implode(', ') }}
                        </p>
                    </div>
                @endif
            </aside>
        </div>
    </div>
@endsection