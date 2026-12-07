@extends('layouts.app')

@section('title', 'Your chats · '.config('centimiter.name'))

@section('content')
    <div class="mx-auto max-w-4xl px-4 py-8 sm:px-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                <img src="{{ config('centimiter.agent_avatar') }}" alt="Mito"
                    class="mito-avatar h-12 w-12 rounded-full bg-white object-cover shadow-lg ring-2 ring-indigo-100">
                <div>
                    <h1 class="text-2xl font-extrabold tracking-tight text-slate-900">Your chats</h1>
                    <p class="mt-0.5 text-sm text-slate-500">
                        @if (auth()->user()->canReviewChats())
                            Every chat is analysed when it ends and the report is sent to your email.
                        @else
                            Talk about anything. When a chat ends, a trusted adult is kept in the loop.
                        @endif
                    </p>
                </div>
            </div>

            <form method="POST" action="{{ route('chat.store') }}">
                @csrf
                <x-button type="submit" class="py-2.5">✦ Start a new chat</x-button>
            </form>
        </div>

        <x-flash-message variant="warning" class="mt-6">
            This is an automated support tool, not a doctor or an emergency service. If you are in
            immediate danger, contact your local emergency number now.
        </x-flash-message>

        @if ($conversations->isEmpty())
            <div class="mt-8 animate-rise rounded-[1.75rem] border-2 border-dashed border-indigo-200 bg-white/70 p-10 text-center backdrop-blur">
                <img src="{{ config('centimiter.agent_avatar') }}" alt="Mito"
                    class="mito-avatar mx-auto h-20 w-20 rounded-full bg-white object-cover shadow-xl ring-2 ring-indigo-100">
                <p class="mt-4 text-base font-bold text-slate-800">Mito is ready when you are ✦</p>
                <p class="mx-auto mt-1 max-w-sm text-sm text-slate-500">
                    When you are ready, start a chat. You can type or speak — whatever is on your mind.
                </p>
            </div>
        @else
            <ul class="mt-6 space-y-3">
                @foreach ($conversations as $conversation)
                    @php
                        // Students see their chats, never the analysis of them.
                        $analysis = auth()->user()->canReviewChats() ? $conversation->latestAnalysis : null;
                        $isClosed = $conversation->status === \App\Enums\ConversationStatus::Closed;
                    @endphp
                    <li>
                        <a href="{{ route('chat.show', $conversation) }}"
                            class="card-lift block rounded-2xl bg-white/85 p-4 shadow-md shadow-indigo-600/5 ring-1 ring-white backdrop-blur transition hover:shadow-lg hover:shadow-indigo-600/10 hover:ring-indigo-200">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-bold text-slate-800">
                                        {{ $conversation->title }}
                                    </p>
                                    <p class="mt-1 text-xs text-slate-500">
                                        {{ $conversation->message_count }} messages ·
                                        {{ $conversation->last_message_at?->diffForHumans() ?? 'no activity' }}
                                        @if ($conversation->status === \App\Enums\ConversationStatus::Closed)
                                            · ended ({{ $conversation->trigger }})
                                        @endif
                                    </p>
                                </div>

                                <div class="flex shrink-0 flex-wrap items-center gap-1.5">
                                    @if ($conversation->review)
                                        <span class="rounded-full bg-amber-50 px-2 py-0.5 text-xs font-bold text-amber-600 ring-1 ring-inset ring-amber-600/20">
                                            {{ $conversation->review->rating }}★
                                        </span>
                                    @endif

                                    @if ($analysis)
                                        <x-risk-badge :level="$analysis->risk_level" />
                                        <span class="rounded-full bg-indigo-50 px-2 py-0.5 text-xs font-medium text-indigo-700 ring-1 ring-inset ring-indigo-600/20">
                                            {{ $analysis->dominant_emotion->emoji() }} {{ $analysis->dominant_emotion->label() }}
                                        </span>
                                    @elseif (auth()->user()->canReviewChats())
                                        <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-600">
                                            Not yet analysed
                                        </span>
                                    @else
                                        <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $isClosed ? 'bg-slate-100 text-slate-600' : 'bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/20' }}">
                                            {{ $isClosed ? 'Ended' : 'Open' }}
                                        </span>
                                    @endif
                                </div>
                            </div>

                            @if ($analysis)
                                <p class="mt-3 line-clamp-2 text-sm leading-relaxed text-slate-600">{{ $analysis->summary }}</p>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>

            <div class="mt-6">{{ $conversations->links() }}</div>
        @endif

        <p class="mt-8 text-xs text-slate-500">
            A chat ends automatically after {{ $idleTimeoutMinutes }} {{ \Illuminate\Support\Str::plural('minute', $idleTimeoutMinutes) }} of quiet, or when you close the page.
        </p>
    </div>
@endsection
