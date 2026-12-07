<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ config('centimiter.name') }} with Mito ✦</title>
    <link rel="icon" href="/favicon.ico" sizes="any">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="app-aurora font-sans text-slate-900 antialiased">
    @php
        $homeUrl = auth()->check()
            ? (auth()->user()->canReviewChats() ? route('teacher.dashboard') : route('chat.index'))
            : route('register');
        $homeLabel = auth()->check()
            ? (auth()->user()->canReviewChats() ? 'Open the review queue' : 'Start chatting with Mito ✦')
            : 'Meet Mito — it\'s free';
    @endphp

    <header class="sticky top-0 z-40 border-b border-white/60 bg-white/75 backdrop-blur-xl">
        <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-3 sm:px-6">
            <a href="{{ route('home') }}" class="flex min-w-0 items-center gap-2.5">
                <img src="{{ config('centimiter.agent_avatar') }}" alt="Mito"
                    class="mito-avatar h-9 w-9 shrink-0 rounded-full bg-white object-cover shadow-md ring-2 ring-indigo-100">
                <span class="truncate text-base font-bold tracking-tight sm:text-lg">
                    {{ config('centimiter.name') }} <span class="font-medium text-indigo-500">with Mito ✦</span>
                </span>
            </a>

            <nav class="flex shrink-0 items-center gap-2 text-sm font-semibold">
                <a href="#how-it-works" class="hidden rounded-xl px-3 py-2 text-slate-600 transition hover:bg-white hover:shadow-sm md:block">How it works</a>
                @guest
                    <a href="{{ route('login') }}" class="rounded-xl px-3 py-2 text-slate-600 transition hover:bg-white hover:shadow-sm">Sign in</a>
                    <a href="{{ route('register') }}" class="btn-shine hidden rounded-xl bg-indigo-600 px-4 py-2 text-white shadow-md shadow-indigo-600/25 transition hover:bg-indigo-500 sm:block">Create an account</a>
                @else
                    <a href="{{ $homeUrl }}" class="btn-shine rounded-xl bg-indigo-600 px-4 py-2 text-white shadow-md shadow-indigo-600/25 transition hover:bg-indigo-500">
                        {{ auth()->user()->canReviewChats() ? 'Review queue' : 'My chats' }}
                    </a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="rounded-xl px-3 py-2 text-slate-500 transition hover:bg-white hover:text-slate-700 hover:shadow-sm">Sign out</button>
                    </form>
                @endguest
            </nav>
        </div>
    </header>

    <main class="mx-auto max-w-6xl overflow-x-clip px-4 sm:px-6">
        {{-- Hero --}}
        <section class="grid items-center gap-12 py-12 sm:py-16 lg:grid-cols-[1.1fr_1fr] lg:py-20">
            <div class="animate-rise text-center lg:text-left">
                <p class="inline-flex items-center gap-1.5 rounded-full bg-white/80 px-3 py-1 text-xs font-semibold text-indigo-700 shadow-sm ring-1 ring-indigo-200/70 backdrop-blur">
                    <span class="h-1.5 w-1.5 animate-pulse rounded-full bg-emerald-500"></span>
                    A private place to talk · bullying spotted early
                </p>
                <h1 class="mt-5 text-4xl font-extrabold leading-[1.08] tracking-tight sm:text-5xl lg:text-[3.4rem]">
                    Meet Mito, the little star who <span class="text-gradient">actually listens.</span>
                </h1>
                <p class="mx-auto mt-5 max-w-xl text-base leading-relaxed text-slate-600 sm:text-lg lg:mx-0">
                    A wellbeing companion for secondary school students. Type or just talk — Mito listens, notices
                    how you feel from your words <em>and</em> your voice, and makes sure the right adult hears about it.
                </p>

                <div class="mt-8 flex flex-wrap justify-center gap-3 lg:justify-start">
                    <a href="{{ $homeUrl }}"
                        class="btn-shine rounded-xl bg-indigo-600 px-6 py-3 text-sm font-semibold text-white shadow-lg shadow-indigo-600/30 transition hover:bg-indigo-500 active:scale-[0.98]">
                        {{ $homeLabel }}
                    </a>
                    @guest
                        <a href="{{ route('login') }}"
                            class="rounded-xl bg-white/80 px-6 py-3 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-slate-200 backdrop-blur transition hover:ring-indigo-300 active:scale-[0.98]">
                            Sign in
                        </a>
                    @endguest
                </div>

                <ul class="mt-8 flex flex-wrap justify-center gap-x-5 gap-y-2 text-xs font-medium text-slate-500 lg:justify-start">
                    @foreach (['Private by design', 'Type or speak', 'Reports to parents & teachers'] as $point)
                        <li class="flex items-center gap-1.5">
                            <svg class="h-4 w-4 text-emerald-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"
                                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M20 6 9 17l-5-5" />
                            </svg>
                            {{ $point }}
                        </li>
                    @endforeach
                </ul>
            </div>

            <div class="relative mx-auto w-full max-w-md animate-rise" data-tilt>
                <div class="absolute -inset-6 rounded-[2.5rem] bg-gradient-to-br from-indigo-400/20 via-fuchsia-400/20 to-indigo-400/20 blur-2xl"></div>
                <div class="relative overflow-hidden rounded-[2rem] bg-white/90 shadow-2xl shadow-indigo-600/15 ring-1 ring-white backdrop-blur">
                    <div class="flex items-center gap-3 border-b border-slate-100 px-5 py-4">
                        <div class="relative shrink-0">
                            <img src="{{ config('centimiter.agent_avatar') }}" alt="Mito"
                                class="mito-avatar h-11 w-11 rounded-full bg-white object-cover shadow-md ring-2 ring-indigo-100">
                            <span class="absolute -bottom-0.5 -right-0.5 h-3 w-3 rounded-full bg-emerald-500 ring-2 ring-white"></span>
                        </div>
                        <div class="min-w-0">
                            <p class="text-sm font-bold text-slate-800">Mito ✦</p>
                            <p class="text-xs text-slate-500">online · usually replies in seconds</p>
                        </div>
                    </div>

                    {{-- Live demo: typed out by resources/js/welcome.js. Static fallback inside for no-JS. --}}
                    <div data-demo-chat class="min-h-[14rem] space-y-3 bg-gradient-to-b from-indigo-50/60 to-fuchsia-50/30 px-5 py-5 text-sm" aria-live="polite">
                        <div class="ml-auto w-fit max-w-[85%] rounded-2xl rounded-br-sm bg-indigo-600 px-4 py-2.5 text-white shadow-md shadow-indigo-600/25">
                            Someone's been leaving me out at lunch…
                        </div>
                        <div class="w-fit max-w-[85%] rounded-2xl rounded-bl-sm bg-white px-4 py-2.5 text-slate-700 shadow-sm ring-1 ring-slate-200/70">
                            Ugh, that hurts to hear. Being left out stings, and it makes complete sense you feel that way. Want to tell me what happened? ✦
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 px-5 py-3">
                        <div class="inline-flex rounded-xl bg-slate-100 p-1 text-xs font-semibold" role="group" aria-label="Preview as">
                            <button type="button" data-demo-role="student" aria-pressed="true"
                                class="rounded-lg px-3 py-1.5 text-slate-600 transition data-[active=true]:bg-white data-[active=true]:text-indigo-700 data-[active=true]:shadow-sm" data-active="true">Student view</button>
                            <button type="button" data-demo-role="teacher" aria-pressed="false"
                                class="rounded-lg px-3 py-1.5 text-slate-600 transition data-[active=true]:bg-white data-[active=true]:text-indigo-700 data-[active=true]:shadow-sm" data-active="false">Teacher view</button>
                        </div>
                        <button type="button" data-demo-replay
                            class="rounded-xl px-3 py-1.5 text-xs font-semibold text-indigo-600 ring-1 ring-indigo-200 transition hover:bg-indigo-50 active:scale-95">
                            ↻ Replay
                        </button>
                    </div>
                </div>
            </div>
        </section>

        {{-- How it works --}}
        <section id="how-it-works" class="scroll-mt-20 py-10" data-reveal>
            <div class="mx-auto max-w-2xl text-center">
                <h2 class="text-2xl font-extrabold tracking-tight sm:text-3xl">How it works</h2>
                <p class="mt-2 text-sm text-slate-500 sm:text-base">Three steps, no forms to fill in.</p>
            </div>

            <ol class="mt-8 grid gap-4 sm:grid-cols-3">
                @foreach ([
                    ['icon' => 'M7.9 20A9 9 0 1 0 4 16.1L2 22Z', 'title' => 'Talk to Mito', 'body' => 'Type, or tap the microphone and speak. Your words appear live as you talk.'],
                    ['icon' => 'M12 3l1.9 5.8H20l-4.9 3.6 1.9 5.8L12 14.6l-4.9 3.6 1.9-5.8L4 8.8h6.1Z', 'title' => 'Mito notices', 'body' => 'Every message is read for feelings and bullying — and spoken messages for tone of voice too.'],
                    ['icon' => 'M4 4h16v16H4z M22 6l-10 7L2 6', 'title' => 'The right adult hears', 'body' => 'When the chat ends, a report is emailed to a parent or school contact, and teachers see it in their review queue.'],
                ] as $index => $step)
                    <li class="card-lift relative rounded-2xl bg-white/85 p-6 shadow-md shadow-indigo-600/5 ring-1 ring-white backdrop-blur">
                        <div class="flex items-center gap-3">
                            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-indigo-500 to-violet-600 text-white shadow-md shadow-indigo-600/25">
                                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"
                                    stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="{{ $step['icon'] }}" />
                                </svg>
                            </span>
                            <span class="text-xs font-bold uppercase tracking-wider text-indigo-400">Step {{ $index + 1 }}</span>
                        </div>
                        <h3 class="mt-4 text-base font-bold text-slate-800">{{ $step['title'] }}</h3>
                        <p class="mt-1.5 text-sm leading-relaxed text-slate-600">{{ $step['body'] }}</p>
                    </li>
                @endforeach
            </ol>
        </section>

        {{-- Details, expandable --}}
        <section class="py-10" data-reveal>
            <div class="mx-auto max-w-2xl text-center">
                <h2 class="text-2xl font-extrabold tracking-tight sm:text-3xl">Built for students, trusted by schools</h2>
                <p class="mt-2 text-sm text-slate-500 sm:text-base">Tap a card to learn more.</p>
            </div>

            <dl class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ([
                    ['title' => 'Talk naturally', 'body' => 'Type, or use the microphone. Mito asks one thing at a time and never promises secrecy.', 'more' => 'Speech is turned into text in your browser, and the recording is kept so a teacher can listen back.'],
                    ['title' => 'Hears your tone', 'body' => 'Spoken messages are checked for how you sound — quiet, shaky, raised — not just what you say.', 'more' => 'Loudness, pitch, pace and pauses are measured on your device and combined with your words. It is an estimate, never a diagnosis.'],
                    ['title' => 'Caught automatically', 'body' => 'A chat is analysed when you tap End chat, after a quiet minute, or when the page closes.', 'more' => 'Every analysis scores emotion and bullying risk, with the exact words behind each finding.'],
                    ['title' => 'Shared carefully', 'body' => "A student's report goes to their parent or school contact; a teacher's goes to their own inbox.", 'more' => 'Teachers also get a review queue with risk badges, so nothing serious slips through.'],
                ] as $feature)
                    <div data-feature tabindex="0" role="button" aria-expanded="false" title="Click to learn more"
                        class="card-lift cursor-pointer rounded-2xl bg-white/85 p-5 shadow-md shadow-indigo-600/5 ring-1 ring-white backdrop-blur transition data-[open=true]:ring-2 data-[open=true]:ring-indigo-400" data-open="false">
                        <dt class="flex items-center justify-between gap-2 text-sm font-bold text-slate-800">
                            {{ $feature['title'] }}
                            <span data-feature-chevron class="text-indigo-400 transition-transform">›</span>
                        </dt>
                        <dd class="mt-1.5 text-sm leading-relaxed text-slate-600">{{ $feature['body'] }}</dd>
                        <dd data-feature-more hidden class="mt-2 border-t border-slate-100 pt-2 text-[13px] leading-relaxed text-indigo-900/80">{{ $feature['more'] }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>

        {{-- Closing call to action --}}
        <section class="py-10" data-reveal>
            <div class="relative overflow-hidden rounded-[2rem] bg-gradient-to-br from-indigo-600 via-violet-600 to-fuchsia-600 px-6 py-10 text-center text-white shadow-xl shadow-indigo-600/25 sm:px-12">
                <img src="{{ config('centimiter.agent_avatar') }}" alt=""
                    class="mito-avatar mx-auto h-16 w-16 rounded-full bg-white object-cover shadow-lg ring-4 ring-white/30">
                <h2 class="mt-4 text-2xl font-extrabold tracking-tight sm:text-3xl">Whatever it is, you don't have to carry it alone.</h2>
                <p class="mx-auto mt-2 max-w-xl text-sm text-indigo-100 sm:text-base">Mito is here any time — and makes sure a trusted adult knows when it matters.</p>
                <a href="{{ $homeUrl }}"
                    class="mt-6 inline-block rounded-xl bg-white px-6 py-3 text-sm font-semibold text-indigo-700 shadow-lg transition hover:bg-indigo-50 active:scale-[0.98]">
                    {{ $homeLabel }}
                </a>
            </div>
        </section>
    </main>

    <footer class="mt-6 border-t border-white/60 bg-white/70 backdrop-blur-xl">
        <div class="mx-auto max-w-6xl px-4 py-8 text-center text-xs leading-relaxed text-slate-500 sm:px-6">
            {{ config('centimiter.name') }} is not a doctor, therapist, or emergency service. Crisis language is
            detected automatically and always prompts advice to contact a trusted adult or a crisis line.
            If you or someone else is in immediate danger, contact your local emergency number.
        </div>
    </footer>
</body>
</html>
