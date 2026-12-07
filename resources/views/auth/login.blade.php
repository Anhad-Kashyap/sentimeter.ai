@extends('layouts.app')

@section('title', 'Sign in · '.config('centimiter.name'))

@section('content')
    <div class="mx-auto flex max-w-md flex-col justify-center px-4 py-10 sm:px-6">
        <div class="animate-rise rounded-[1.75rem] bg-white/85 p-6 shadow-xl shadow-indigo-600/10 ring-1 ring-white backdrop-blur sm:p-8">
            <div class="flex items-center gap-3">
                <img src="{{ config('centimiter.agent_avatar') }}" alt="Mito"
                    class="mito-avatar h-12 w-12 rounded-full bg-white object-cover shadow-lg ring-2 ring-indigo-100">
                <div>
                    <h1 class="text-xl font-bold tracking-tight text-slate-900">Welcome back</h1>
                    <p class="mt-0.5 text-sm text-slate-500">
                        Students chat. Teachers review.
                    </p>
                </div>
            </div>

            @if ($errors->any())
                <x-flash-message variant="error" class="mt-5">
                    <ul class="list-disc space-y-1 pl-4">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </x-flash-message>
            @endif

            <form method="POST" action="{{ route('login') }}" class="mt-6 space-y-5">
                @csrf

                <x-input label="Email" name="email" type="email" :value="old('email')" required autofocus />

                <x-input label="Password" name="password" type="password" required />

                <label class="flex items-center gap-2 text-sm text-slate-600">
                    <input type="checkbox" name="remember" value="1"
                        class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-600">
                    Keep me signed in
                </label>

                <x-button type="submit" class="w-full py-2.5">Sign in</x-button>
            </form>

            <p class="mt-6 text-center text-sm text-slate-500">
                No account yet?
                <a href="{{ route('register') }}" class="font-semibold text-indigo-600 hover:text-indigo-500">Create one — it's free</a>
            </p>
        </div>
    </div>
@endsection
