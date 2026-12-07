@extends('layouts.app')

@section('title', $analysis->user->name.' · Chat report')

@section('content')
    <div class="mx-auto max-w-6xl px-4 py-8 sm:px-6">
        <a href="{{ route('teacher.dashboard') }}"
            class="text-xs font-medium text-indigo-600 hover:text-indigo-500">← Review queue</a>

        <div class="mt-2 flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-2xl font-extrabold tracking-tight text-slate-900">
                    Chat report: {{ $analysis->user->name }}
                </h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $analysis->user->classLabel() ?: 'Year not recorded' }} ·
                    analysed {{ $analysis->analyzed_at?->diffForHumans() ?? 'just now' }}
                    @if ($analysis->model_used)
                        · model <span class="font-mono text-xs">{{ $analysis->model_used }}</span>
                    @endif
                </p>
            </div>

            <div class="flex items-center gap-2">
                <x-risk-badge :level="$analysis->risk_level" />
                <a href="{{ route('teacher.students.show', $analysis->user) }}"
                    class="rounded-lg bg-white px-3 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 hover:bg-slate-50">
                    Full history
                </a>
            </div>
        </div>

        @if (auth()->user()->isAdmin())
            <form method="POST" action="{{ route('admin.conversations.destroy', $analysis->conversation) }}" class="mt-4"
                onsubmit="return confirm('Delete this chat and its report? This cannot be undone.');">
                @csrf
                @method('DELETE')
                <button type="submit"
                    class="rounded-lg bg-white px-3 py-2 text-sm font-semibold text-rose-700 shadow-sm ring-1 ring-inset ring-rose-300 hover:bg-rose-50">
                    Delete this chat and its report
                </button>
            </form>
        @endif

        <div class="mt-6 grid gap-6 lg:grid-cols-3">
            <div class="lg:col-span-2">
                <div class="rounded-2xl bg-white/85 p-5 shadow-md shadow-indigo-600/5 ring-1 ring-white backdrop-blur">
                    <h2 class="text-sm font-bold text-slate-800">Summary</h2>
                    <p class="mt-2 text-sm leading-relaxed text-slate-700">{{ $analysis->summary }}</p>

                    <dl class="mt-5 grid grid-cols-2 gap-4 sm:grid-cols-4">
                        <div>
                            <dt class="text-xs font-medium text-slate-500">Bullying score</dt>
                            <dd class="mt-0.5 text-xl font-semibold tabular-nums">{{ $analysis->bully_score }}<span class="text-sm text-slate-400">/100</span></dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-slate-500">Dominant emotion</dt>
                            <dd class="mt-0.5 text-xl font-semibold">
                                {{ $analysis->dominant_emotion->emoji() }}
                                <span class="text-base">{{ $analysis->dominant_emotion->label() }}</span>
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-slate-500">Detected</dt>
                            <dd class="mt-0.5 text-xl font-semibold">{{ $analysis->bully_detected ? 'Yes' : 'No' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-slate-500">Report emailed</dt>
                            <dd class="mt-0.5 text-sm font-medium">
                                {{ $analysis->wasReported() ? $analysis->report_emailed_at->diffForHumans() : 'Not yet' }}
                            </dd>
                        </div>
                    </dl>

                    @if ($categories->isNotEmpty())
                        <div class="mt-5">
                            <h3 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Categories flagged</h3>
                            <x-category-chips :categories="$categories" class="mt-2" />
                        </div>
                    @endif

                    @if ($recommendations->isNotEmpty())
                        <div class="mt-5 rounded-2xl bg-gradient-to-br from-indigo-50 to-fuchsia-50 p-4 ring-1 ring-indigo-100">
                            <h3 class="text-xs font-semibold uppercase tracking-wide text-indigo-900">Suggested next steps</h3>
                            <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-indigo-900">
                                @foreach ($recommendations as $recommendation)
                                    <li>{{ $recommendation }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @if ($quotes->isNotEmpty())
                        <div class="mt-5">
                            <h3 class="text-xs font-semibold uppercase tracking-wide text-slate-500">What the student said</h3>
                            <blockquote class="mt-2 space-y-3">
                                @foreach ($quotes as $quote)
                                    <div class="border-l-2 border-indigo-300 pl-3">
                                        <p class="text-sm italic leading-relaxed text-slate-700">“{{ $quote['quote'] }}”</p>
                                        <p class="mt-1 text-xs text-slate-500">
                                            @if (! empty($quote['category']))
                                                <span class="font-medium text-slate-600">
                                                    {{ \App\Enums\BullyCategory::tryFrom($quote['category'])?->label() ?? $quote['category'] }}
                                                </span> ·
                                            @endif
                                            {{ $quote['why'] ?? 'flagged by the analysis' }}
                                        </p>
                                    </div>
                                @endforeach
                            </blockquote>
                        </div>
                    @endif
                </div>

                <div class="mt-6 rounded-2xl bg-white/85 p-5 shadow-md shadow-indigo-600/5 ring-1 ring-white backdrop-blur">
                    <h2 class="text-sm font-bold text-slate-800">Transcript</h2>
                    <p class="mt-1 text-xs text-slate-500">
                        Exactly what the student wrote and what the AI replied. Spoken turns show recognition confidence.
                    </p>

                    <ol class="mt-4 space-y-3">
                        @forelse ($messages as $message)
                            @php $isStudent = $message->isStudentAuthored(); @endphp
                            <li class="flex {{ $isStudent ? 'justify-end' : 'justify-start' }}">
                                <div class="max-w-[90%] rounded-xl px-3.5 py-2.5 text-sm {{ $isStudent
                                    ? 'bg-indigo-50 text-slate-800 ring-1 ring-inset ring-indigo-200'
                                    : 'bg-slate-50 text-slate-600' }}">
                                    <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                                        {{ $isStudent ? $message->conversation->user->name : config('centimiter.name') }}
                                        @if ($message->emotion)
                                            · {{ $message->emotion->emoji() }} {{ $message->emotion->label() }}
                                        @endif
                                    </p>
                                    <p class="mt-1 whitespace-pre-wrap leading-relaxed">{{ $message->content }}</p>

                                    @if ($message->is_voice)
                                        <p class="mt-1 text-[11px] text-slate-500">
                                            Spoken @if ($message->voice_confidence) · {{ round($message->voice_confidence * 100) }}% clear @endif
                                        </p>
                                    @endif

                                    @if ($message->hasVoiceTone())
                                        <p class="mt-1 text-[11px] font-medium {{ $message->voice_emotion->textClasses() }}">
                                            Voice tone: {{ $message->voice_emotion->emoji() }} {{ $message->voice_emotion->label() }}
                                            ({{ $message->voice_emotion_score }}/100)
                                            @if ($message->voice_cues)
                                                <span class="font-normal text-slate-500">· {{ implode(', ', $message->voice_cues) }}</span>
                                            @endif
                                        </p>
                                    @endif

                                    @if ($message->hasVoiceAudio())
                                        <audio controls preload="none"
                                            src="{{ route('messages.audio', $message) }}"
                                            class="mt-2 w-full max-w-xs"></audio>
                                    @endif
                                </div>
                            </li>
                        @empty
                            <li class="text-sm text-slate-500">No messages were stored for this conversation.</li>
                        @endforelse
                    </ol>
                </div>
            </div>

            <aside class="space-y-6">
                <div class="rounded-2xl bg-white/85 p-5 shadow-md shadow-indigo-600/5 ring-1 ring-white backdrop-blur">
                    <h2 class="text-sm font-bold text-slate-800">Emotion breakdown</h2>
                    <x-emotion-bars :emotions="$emotions" class="mt-3" />
                </div>

                @if ($voiceTones->isNotEmpty())
                    <div class="rounded-2xl bg-white/85 p-5 shadow-md shadow-indigo-600/5 ring-1 ring-white backdrop-blur">
                        <h2 class="text-sm font-bold text-slate-800">How they sounded</h2>
                        <p class="mt-1 text-xs text-slate-500">
                            Voice tone of {{ $voiceTones->count() }} spoken {{ \Illuminate\Support\Str::plural('message', $voiceTones->count()) }},
                            estimated from loudness, pitch, pace and pauses. An automated estimate — read it with the words.
                        </p>

                        <ol class="mt-3 space-y-2.5">
                            @foreach ($voiceTones as $message)
                                <li class="text-xs">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="font-medium {{ $message->voice_emotion->textClasses() }}">
                                            {{ $message->voice_emotion->emoji() }} {{ $message->voice_emotion->label() }}
                                        </span>
                                        <span class="tabular-nums text-slate-400">{{ $message->voice_emotion_score }}</span>
                                    </div>
                                    @if ($message->voice_cues)
                                        <p class="mt-0.5 text-slate-500">{{ implode(', ', $message->voice_cues) }}</p>
                                    @endif
                                    <p class="mt-0.5 line-clamp-2 text-slate-400">
                                        “{{ \Illuminate\Support\Str::limit($message->content, 90) }}”
                                    </p>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                @endif

                @if ($timeline->isNotEmpty())
                    <div class="rounded-2xl bg-white/85 p-5 shadow-md shadow-indigo-600/5 ring-1 ring-white backdrop-blur">
                        <h2 class="text-sm font-bold text-slate-800">How it moved</h2>
                        <p class="mt-1 text-xs text-slate-500">Emotion carried by each significant message.</p>

                        <ol class="mt-3 space-y-2.5">
                            @foreach ($timeline as $point)
                                <li class="text-xs">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="font-medium {{ $point['emotion']->textClasses() }}">
                                            {{ $point['emotion']->emoji() }} {{ $point['emotion']->label() }}
                                        </span>
                                        <span class="tabular-nums text-slate-400">{{ $point['score'] }}</span>
                                    </div>
                                    <p class="mt-0.5 line-clamp-2 text-slate-500">
                                        “{{ \Illuminate\Support\Str::limit($point['message']->content, 90) }}”
                                    </p>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                @endif

                <div class="rounded-2xl bg-white/85 p-5 shadow-md shadow-indigo-600/5 ring-1 ring-white backdrop-blur">
                    <h2 class="text-sm font-bold text-slate-800">Mark as reviewed</h2>

                    @if ($analysis->isAcknowledged())
                        <p class="mt-2 text-xs text-slate-500">
                            Acknowledged {{ $analysis->acknowledged_at->diffForHumans() }}
                            @if ($analysis->acknowledgedBy) by {{ $analysis->acknowledgedBy->name }} @endif.
                        </p>
                    @endif

                    <form method="POST" action="{{ route('teacher.analyses.update', $analysis) }}" class="mt-3 space-y-3">
                        @csrf
                        @method('PATCH')

                        <label for="teacher_note" class="block text-xs font-medium text-slate-600">
                            What you did
                        </label>
                        <textarea id="teacher_note" name="teacher_note" rows="4"
                            placeholder="Spoke to the student, informed the pastoral lead…"
                            class="w-full rounded-lg border-0 px-3 py-2 text-sm shadow-sm ring-1 ring-inset ring-slate-300 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-600">{{ $analysis->teacher_note }}</textarea>

                        <div class="flex items-center gap-2">
                            <x-button type="submit">Save and acknowledge</x-button>

                            @if ($analysis->isAcknowledged())
                                <x-button type="submit" name="acknowledged" value="0" variant="ghost">
                                    Reopen
                                </x-button>
                            @endif
                        </div>
                    </form>
                </div>
            </aside>
        </div>
    </div>
@endsection