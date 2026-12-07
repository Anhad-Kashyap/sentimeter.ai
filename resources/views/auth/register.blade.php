@extends('layouts.app')

@section('title', 'Create an account · '.config('centimiter.name'))

@section('content')
    <div class="mx-auto max-w-2xl px-4 py-10 sm:px-6">
        <div class="animate-rise rounded-[1.75rem] bg-white/85 p-6 shadow-xl shadow-indigo-600/10 ring-1 ring-white backdrop-blur sm:p-8">
            <div class="flex items-center gap-3">
                <img src="{{ config('centimiter.agent_avatar') }}" alt="Mito"
                    class="mito-avatar h-12 w-12 rounded-full bg-white object-cover shadow-lg ring-2 ring-indigo-100">
                <div>
                    <h1 class="text-xl font-bold tracking-tight text-slate-900">Create an account</h1>
                    <p class="mt-0.5 text-sm text-slate-500">
                        Pick student if you want to chat with Mito. Pick teacher to review student wellbeing.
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

            <form method="POST" action="{{ route('register') }}" class="mt-6 space-y-5">
                @csrf

                <fieldset>
                    <legend class="block text-sm font-semibold text-slate-700">I am joining as</legend>
                    <div class="mt-2 grid gap-3 sm:grid-cols-2">
                        @foreach (\App\Enums\UserRole::registrable() as $role)
                            <label class="relative flex cursor-pointer items-start gap-3 rounded-2xl bg-white/60 p-3.5 ring-1 ring-slate-200 transition hover:ring-indigo-300 has-checked:bg-indigo-50/80 has-checked:shadow-md has-checked:shadow-indigo-600/10 has-checked:ring-2 has-checked:ring-indigo-500">
                                <input type="radio" name="role" value="{{ $role->value }}"
                                    @checked(old('role', \App\Enums\UserRole::Student->value) === $role->value)
                                    class="mt-0.5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-600"
                                    data-role-radio>
                                <span>
                                    <span class="block text-sm font-bold text-slate-800">{{ $role->label() }}</span>
                                    <span class="mt-0.5 block text-xs text-slate-500">
                                        {{ $role === \App\Enums\UserRole::Student
                                            ? 'Chat with Mito and review your own sessions.'
                                            : 'See the review queue and student wellbeing reports.' }}
                                    </span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <x-input label="Full name" name="name" :value="old('name')" required />

                <x-input label="Email" name="email" type="email" :value="old('email')" required
                    hint="This is where your report is sent." />

                <x-input label="Password" name="password" type="password" required
                    hint="At least 8 characters." />

                <x-input label="Confirm password" name="password_confirmation" type="password" required />

                <div data-role-panel="student">
                    <x-input label="Parent or school email" name="guardian_email" type="email"
                        :value="old('guardian_email')" required
                        hint="A trusted adult we can reach if we're ever worried about you." />
                </div>

                <div data-role-panel="teacher" hidden>
                    <x-input label="Subject or pastoral lead role" name="subject" :value="old('subject')"
                        placeholder="e.g. Pastoral care" />
                </div>

                <x-button type="submit" class="w-full py-2.5">Create account</x-button>
            </form>

            <p class="mt-6 text-center text-sm text-slate-500">
                Already registered?
                <a href="{{ route('login') }}" class="font-semibold text-indigo-600 hover:text-indigo-500">Sign in</a>
            </p>
        </div>
    </div>
@endsection
