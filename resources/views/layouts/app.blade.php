<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', config('sentimeter.name'))</title>
    <link rel="icon" href="/favicon.ico" sizes="any">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="app-aurora h-full font-sans text-slate-900 antialiased">
    <div class="flex min-h-full flex-col">
        <header class="sticky top-0 z-40 border-b border-white/60 bg-white/75 shadow-[0_1px_12px_rgb(79_70_229/0.06)] backdrop-blur-xl">
            <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-2.5 sm:px-6">
                <a href="{{ route('home') }}" class="group flex min-w-0 items-center gap-2.5">
                    <img src="{{ config('sentimeter.agent_avatar') }}" alt="Mito"
                        class="mito-avatar h-9 w-9 rounded-full bg-white object-cover shadow-md ring-2 ring-indigo-100 transition group-hover:ring-indigo-300">
                    <span class="hidden leading-tight sm:block">
                        <span class="block text-[15px] font-bold tracking-tight">{{ config('sentimeter.name') }}</span>
                        <span class="block text-[11px] font-medium text-indigo-500">with Mito ✦</span>
                    </span>
                </a>

                @auth
                    <nav class="flex shrink-0 items-center gap-1 text-sm">
                        @if (auth()->user()->canReviewChats())
                            <x-nav-link href="{{ route('teacher.dashboard') }}"
                                :active="request()->routeIs('teacher.*')">Review queue</x-nav-link>
                        @else
                            <x-nav-link href="{{ route('chat.index') }}"
                                :active="request()->routeIs('chat.*')">Chat</x-nav-link>
                            <x-nav-link href="{{ route('reviews.index') }}"
                                :active="request()->routeIs('reviews.*')">My reviews</x-nav-link>
                        @endif

                        <span class="ml-2 hidden items-center gap-1.5 rounded-full bg-white py-1 pl-1 pr-3 text-xs font-medium text-slate-600 ring-1 ring-slate-200/80 sm:inline-flex">
                            <span class="flex h-6 w-6 items-center justify-center rounded-full bg-gradient-to-br from-indigo-500 to-fuchsia-500 text-[10px] font-bold text-white">
                                {{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}
                            </span>
                            {{ auth()->user()->name }}
                        </span>

                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit"
                                class="whitespace-nowrap rounded-lg px-2.5 py-1.5 font-medium text-slate-500 transition hover:bg-slate-100 hover:text-slate-700">
                                Sign out
                            </button>
                        </form>
                    </nav>
                @endauth
            </div>
        </header>

        <main class="flex-1">
            @if (session('status'))
                <div class="mx-auto max-w-6xl animate-rise px-4 pt-4 sm:px-6">
                    <x-flash-message>{{ session('status') }}</x-flash-message>
                </div>
            @endif

            @yield('content')
        </main>

        {{-- The conversation screen is immersive, so the footer stays out of its way. --}}
        @unless (request()->routeIs('chat.*'))
            <footer class="mt-10 border-t border-white/60 bg-white/70 backdrop-blur-xl">
                <div class="mx-auto flex max-w-6xl flex-wrap items-start justify-between gap-6 px-4 py-8 sm:px-6">
                    <div class="flex items-start gap-3">
                        <img src="{{ config('sentimeter.agent_avatar') }}" alt="Mito"
                            class="h-10 w-10 rounded-full bg-white object-cover shadow-md ring-2 ring-indigo-100">
                        <div>
                            <p class="text-sm font-bold tracking-tight text-slate-800">{{ config('sentimeter.name') }} <span class="font-medium text-indigo-500">with Mito ✦</span></p>
                            <p class="mt-1 max-w-xl text-xs leading-relaxed text-slate-500">
                                This is an automated wellbeing support tool, not a doctor or an emergency service. If you or
                                someone else is in immediate danger, contact your local emergency number. In the UK, call
                                111111 for non-emergency medical help.
                            </p>
                        </div>
                    </div>
                    <div class="flex gap-2 text-xs font-semibold">
                        @guest
                            <a href="{{ route('login') }}" class="rounded-lg bg-white px-3.5 py-2 text-slate-600 ring-1 ring-slate-200 transition hover:ring-indigo-300">Sign in</a>
                            <a href="{{ route('register') }}" class="rounded-lg bg-indigo-600 px-3.5 py-2 text-white shadow-sm transition hover:bg-indigo-500">Create an account</a>
                        @endguest
                    </div>
                </div>
            </footer>
        @endunless
    </div>
</body>
</html>
