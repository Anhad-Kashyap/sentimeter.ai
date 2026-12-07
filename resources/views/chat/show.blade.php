@extends('layouts.app')

@section('title', $conversation->title.' · '.config('sentimeter.name'))

@section('content')
    @php
        // Students never see the analysis of their own chats; it goes to their
        // parent or school contact. Staff testing the chat see everything.
        $showsAnalysis = auth()->user()->canReviewChats();
    @endphp

    <div class="mx-auto flex h-[calc(100dvh-3.75rem)] max-w-4xl flex-col px-3 py-3 sm:px-6 sm:py-5">
        {{-- The whole chat, header to composer, is wired up by resources/js/chat.js. --}}
        <div data-chat-screen
            data-read-only="{{ $isFinished ? 'true' : 'false' }}"
            data-idle-seconds="{{ $idleTimeoutSeconds }}"
            data-speech-url="{{ route('speech') }}"
            data-mito-avatar="{{ config('sentimeter.agent_avatar') }}"
            data-end-url="{{ route('chat.end', $conversation) }}"
            data-index-url="{{ route('chat.index') }}"
            data-close-url="{{ $closeBeaconUrl }}"
            data-voice-lang="{{ str_replace('_', '-', app()->getLocale()) }}"
            data-student-message-count="{{ $studentMessageCount }}"
            data-support-line="{{ config('sentimeter.crisis.hotlines')[0] ?? '' }}"
            class="group/chat flex min-h-0 flex-1 flex-col overflow-hidden rounded-[1.75rem] bg-white/85 shadow-xl shadow-indigo-600/10 ring-1 ring-white backdrop-blur">

            {{-- Header: who you are talking to, how Mito reads the mood, and End chat. --}}
            <div class="flex shrink-0 items-center gap-3 border-b border-slate-100 bg-white/70 px-3 py-3 sm:px-5">
                <a href="{{ route('chat.index') }}" aria-label="All chats" title="All chats"
                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl text-slate-500 transition hover:bg-slate-100 hover:text-indigo-600">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                        stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="m15 18-6-6 6-6" />
                    </svg>
                </a>

                <div class="relative shrink-0">
                    <x-mito-avatar size="h-10 w-10" data-mito-avatar />
                    <span class="absolute -bottom-0.5 -right-0.5 h-3 w-3 rounded-full bg-emerald-500 ring-2 ring-white"></span>
                </div>

                <div class="min-w-0 flex-1">
                    <h1 class="truncate text-[15px] font-semibold leading-tight tracking-tight text-slate-900">
                        {{ $conversation->title }}
                    </h1>
                    <p class="mt-0.5 flex min-w-0 items-center gap-1.5 text-xs text-slate-500">
                        <span class="group-data-[mito-thinking=true]/chat:hidden">
                            <span class="font-semibold text-slate-700">Mito</span> is here
                        </span>
                        <span class="hidden font-medium text-indigo-600 group-data-[mito-thinking=true]/chat:inline">
                            Mito is typing…
                        </span>
                        @if ($showsAnalysis)
                            <span data-live-mood hidden class="min-w-0 truncate">
                                · senses
                                <span data-live-mood-value class="font-medium text-indigo-700"></span>
                            </span>
                        @endif
                    </p>
                </div>

                @unless ($isFinished)
                    <button type="button" data-end-chat
                        class="inline-flex shrink-0 items-center gap-1.5 rounded-xl bg-white px-3 py-2 text-xs font-semibold text-slate-600 shadow-sm ring-1 ring-slate-200 transition hover:text-rose-600 hover:ring-rose-300 active:scale-[0.98] disabled:cursor-wait disabled:opacity-60 sm:text-sm">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect x="5" y="5" width="14" height="14" rx="3" />
                        </svg>
                        End chat
                    </button>
                @endunless
            </div>

            @if ($showsAnalysis && $conversation->latestAnalysis)
                <details class="group/summary shrink-0 border-b border-slate-100 bg-indigo-50/40 px-4 py-2.5 sm:px-5" @if ($isFinished) open @endif>
                    <summary class="flex cursor-pointer list-none items-center gap-2 text-xs [&::-webkit-details-marker]:hidden">
                        <span class="font-semibold uppercase tracking-wide text-slate-500">How you were feeling</span>
                        <span data-live-emotion
                            class="inline-flex items-center rounded-full bg-white px-2.5 py-0.5 font-medium text-indigo-700 ring-1 ring-inset ring-indigo-600/20">
                            {{ $conversation->latestAnalysis->dominant_emotion->emoji() }}
                            {{ $conversation->latestAnalysis->dominant_emotion->label() }}
                        </span>
                        <x-risk-badge :level="$conversation->latestAnalysis->risk_level" />
                        <span class="ml-auto text-slate-400 transition-transform group-open/summary:rotate-90">›</span>
                    </summary>

                    <div class="max-h-36 overflow-y-auto pt-2">
                        <p class="text-sm leading-relaxed text-slate-600">{{ $conversation->latestAnalysis->summary }}</p>
                        <x-category-chips :categories="$conversation->latestAnalysis->bullyCategoryList()" class="mt-2" />
                    </div>
                </details>
            @endif

            <div data-chat-scroll data-chat-stream
                class="min-h-0 flex-1 space-y-3 overflow-y-auto bg-gradient-to-b from-indigo-50/60 via-transparent to-fuchsia-50/40 px-3 py-4 sm:px-6 sm:py-5">
                @if ($conversation->messages->isEmpty())
                    <div data-chat-empty class="flex h-full min-h-[16rem] flex-col items-center justify-center px-4 text-center">
                        <x-mito-avatar size="h-20 w-20" data-mito-avatar />
                        <p class="mt-4 text-base font-semibold text-slate-800">Hey, I'm <span class="text-indigo-600">Mito</span> ✦</p>
                        <p class="mt-1.5 max-w-sm text-sm leading-relaxed text-slate-500">
                            Whatever is on your mind, you can say it here. Type below, or tap the
                            microphone and just talk.
                        </p>
                        <div class="mt-5 flex flex-wrap justify-center gap-2">
                            @foreach (['Something happened at school today', 'I feel left out', 'I just want to talk'] as $starter)
                                <button type="button" data-chat-starter
                                    class="rounded-full bg-white px-3.5 py-1.5 text-xs font-medium text-slate-600 shadow-sm ring-1 ring-slate-200 transition hover:text-indigo-700 hover:ring-indigo-300 active:scale-95">
                                    {{ $starter }}
                                </button>
                            @endforeach
                        </div>
                    </div>
                @else
                    @foreach ($conversation->messages as $message)
                        @php $isStudent = $message->isStudentAuthored(); @endphp
                        <div class="mito-msg flex items-end gap-2 {{ $isStudent ? 'justify-end' : 'justify-start' }}">
                            @unless ($isStudent)
                                <x-mito-avatar size="h-7 w-7" class="mb-0.5 shrink-0 shadow-sm" data-mito-avatar />
                            @endunless
                            <div class="max-w-[85%] rounded-2xl px-4 py-2.5 text-sm sm:max-w-[75%] {{ $isStudent
                                ? 'rounded-br-md bg-gradient-to-br from-indigo-600 to-violet-600 text-white shadow-md shadow-indigo-600/25'
                                : 'rounded-bl-md bg-white/95 text-slate-800 shadow-md shadow-slate-400/10 ring-1 ring-white backdrop-blur' }}">
                                @unless ($isStudent)
                                    <p class="mb-1 text-[11px] font-semibold tracking-wide text-indigo-500">Mito ✦</p>
                                @endunless
                                <p class="whitespace-pre-wrap break-words leading-relaxed">{{ $message->content }}</p>

                                @if ($message->hasVoiceAudio())
                                    <audio controls preload="none"
                                        src="{{ route('messages.audio', $message) }}"
                                        class="mt-2 h-9 w-full max-w-xs"></audio>
                                @endif

                                <p class="mt-1 text-right text-[10px] font-medium {{ $isStudent ? 'text-indigo-200' : 'text-slate-400' }}">
                                    @if ($message->is_voice)
                                        🎤 Spoken
                                        @if ($message->voice_confidence)
                                            · {{ round($message->voice_confidence * 100) }}% clear
                                        @endif
                                        ·
                                    @endif
                                    {{ $message->created_at?->format('H:i') }}
                                </p>
                            </div>
                        </div>
                    @endforeach
                @endif
            </div>

            <div class="shrink-0 border-t border-slate-100 bg-white/70 px-3 pb-3 pt-2.5 backdrop-blur sm:px-5 sm:pb-4">
                @if ($isFinished)
                    <div class="flex flex-wrap items-center justify-center gap-3 py-1 text-sm text-slate-500">
                        <span>{{ $showsAnalysis ? 'This chat has ended and been analysed.' : 'This chat has ended. You are not alone — we are with you. 💜' }}</span>
                        <form method="POST" action="{{ route('chat.store') }}">
                            @csrf
                            <x-button type="submit" class="py-1.5">Start a new chat ✦</x-button>
                        </form>
                    </div>
                @else
                    <form data-chat-form method="POST"
                        action="{{ route('chat.messages.store', $conversation) }}">
                        @csrf

                        {{-- One pill: the box stays usable while Mito replies; only sending waits. --}}
                        <div class="flex items-end gap-1.5 rounded-2xl bg-white p-1.5 shadow-md shadow-indigo-600/5 ring-1 ring-slate-200 transition focus-within:ring-2 focus-within:ring-indigo-500">
                            <label for="chat-input" class="sr-only">Your message</label>
                            <textarea data-chat-input id="chat-input" name="content" rows="1" required
                                placeholder="Message Mito…"
                                class="block max-h-40 min-h-10 min-w-0 flex-1 resize-none border-0 bg-transparent px-3 py-2 text-sm leading-6 text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-0"></textarea>

                            <button type="button" data-voice-toggle aria-pressed="false"
                                aria-label="Speak instead of typing" title="Speak instead of typing"
                                class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl text-slate-500 transition hover:bg-indigo-50 hover:text-indigo-600 active:scale-95 disabled:cursor-not-allowed disabled:opacity-40">
                                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                    stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M12 2a3 3 0 0 0-3 3v7a3 3 0 0 0 6 0V5a3 3 0 0 0-3-3Z" />
                                    <path d="M19 10v2a7 7 0 0 1-14 0v-2" />
                                    <path d="M12 19v3" />
                                </svg>
                            </button>

                            <button type="submit" data-chat-submit aria-label="Send message" title="Send"
                                class="btn-shine flex h-10 shrink-0 items-center justify-center gap-1.5 rounded-xl bg-gradient-to-b from-indigo-500 to-indigo-600 px-3 text-sm font-semibold text-white shadow-md shadow-indigo-600/25 transition hover:brightness-110 active:scale-95 disabled:cursor-not-allowed disabled:opacity-50 sm:px-4">
                                <svg data-send-icon class="h-[18px] w-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                    stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="m22 2-7 20-4-9-9-4Z" />
                                    <path d="M22 2 11 13" />
                                </svg>
                                <svg data-send-spinner class="hidden h-[18px] w-[18px] animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                    <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity="0.3" stroke-width="3" />
                                    <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round" />
                                </svg>
                                <span class="hidden sm:inline">Send</span>
                            </button>
                        </div>

                        <div class="mt-1.5 flex min-h-5 items-center justify-between gap-3 px-1">
                            <p class="hidden text-[11px] text-slate-400 sm:block">
                                <kbd class="font-sans font-semibold">Enter</kbd> to send ·
                                <kbd class="font-sans font-semibold">Shift + Enter</kbd> for a new line
                            </p>
                            <p data-chat-status data-kind="idle" class="ml-auto truncate text-right text-xs text-slate-400" role="status"
                                aria-live="polite"></p>
                        </div>
                    </form>

                    {{-- Voice recording popup, driven by resources/js/chat.js. --}}
                    <dialog data-voice-dialog data-voice-state="idle" aria-labelledby="voice-dialog-title"
                        class="m-auto w-[min(92vw,26rem)] rounded-[1.75rem] bg-white p-0 text-slate-800 shadow-2xl shadow-indigo-900/20 ring-1 ring-white backdrop:bg-slate-900/40 backdrop:backdrop-blur-sm">
                        <div class="flex flex-col items-center px-6 pb-6 pt-7 text-center">
                            <h2 id="voice-dialog-title" class="text-base font-semibold text-slate-900">
                                Talk to Mito
                            </h2>
                            <p data-voice-dialog-status class="mt-1 text-xs text-slate-500" aria-live="polite">
                                Getting the microphone ready…
                            </p>

                            <div class="relative mt-6 flex h-28 w-28 items-center justify-center">
                                <span data-voice-level
                                    class="absolute inset-0 rounded-full bg-indigo-500/15 transition-transform duration-75"></span>
                                <span class="animate-pulse-ring relative flex h-20 w-20 items-center justify-center rounded-full bg-gradient-to-br from-indigo-600 to-violet-600 text-white shadow-lg shadow-indigo-600/30">
                                    <svg class="h-9 w-9" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                        stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M12 2a3 3 0 0 0-3 3v7a3 3 0 0 0 6 0V5a3 3 0 0 0-3-3Z" />
                                        <path d="M19 10v2a7 7 0 0 1-14 0v-2" />
                                        <path d="M12 19v3" />
                                    </svg>
                                </span>
                            </div>

                            <p data-voice-timer class="mt-4 font-mono text-sm tabular-nums text-slate-500">0:00</p>

                            <p data-voice-transcript data-empty="true"
                                class="mt-4 max-h-36 min-h-[3.5rem] w-full overflow-y-auto rounded-2xl bg-slate-50 px-4 py-3 text-left text-sm leading-relaxed text-slate-700 ring-1 ring-inset ring-slate-200 data-[empty=true]:before:text-slate-400 data-[empty=true]:before:content-['Start_speaking,_your_words_will_appear_here…']"></p>

                            <p data-voice-error hidden
                                class="mt-4 w-full rounded-2xl bg-rose-50 px-4 py-3 text-left text-sm text-rose-700 ring-1 ring-inset ring-rose-600/20"
                                role="alert"></p>

                            <div class="mt-5 flex w-full gap-2">
                                <button type="button" data-voice-cancel
                                    class="flex-1 rounded-xl bg-white px-4 py-2.5 text-sm font-semibold text-slate-600 shadow-sm ring-1 ring-slate-200 transition hover:text-rose-600 hover:ring-rose-300 active:scale-[0.98]">
                                    Cancel
                                </button>
                                <button type="button" data-voice-stop
                                    class="flex-1 rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-md shadow-indigo-600/25 transition hover:bg-indigo-500 active:scale-[0.98] disabled:cursor-not-allowed disabled:opacity-50">
                                    Send
                                </button>
                                <button type="button" data-voice-retry hidden
                                    class="flex-1 rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-md shadow-indigo-600/25 transition hover:bg-indigo-500 active:scale-[0.98]">
                                    Try again
                                </button>
                            </div>
                        </div>
                    </dialog>
                @endif
            </div>
        </div>

        <p class="mt-2 shrink-0 px-1 text-center text-[11px] leading-relaxed text-slate-500">
            When you end the chat, or after {{ $idleTimeoutMinutes }} {{ \Illuminate\Support\Str::plural('minute', $idleTimeoutMinutes) }} of quiet,
            a wellbeing report is emailed — to your parent or school contact if you are a student, or to your own inbox if you are a teacher.
        </p>
    </div>

    @vite(['resources/js/chat.js'])
@endsection
