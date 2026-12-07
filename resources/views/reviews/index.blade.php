@extends('layouts.app')

@section('title', 'My reviews · '.config('sentimeter.name'))

@section('content')
    <div class="mx-auto max-w-4xl px-4 py-8 sm:px-6">
        <div class="flex items-center gap-3">
            <div class="flex h-12 w-12 items-center justify-center rounded-2xl bg-gradient-to-br from-amber-400 to-orange-500 text-2xl shadow-lg shadow-amber-500/25">★</div>
            <div>
                <h1 class="text-2xl font-extrabold tracking-tight text-slate-900">Your reviews</h1>
                <p class="mt-0.5 text-sm text-slate-500">
                    Tell us how Mito did. Your feedback helps your school improve the support it gives.
                </p>
            </div>
        </div>

        <div class="mt-5 rounded-2xl bg-white/85 p-5 shadow-md shadow-indigo-600/5 ring-1 ring-white backdrop-blur">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Your average rating</p>
            <p class="mt-1 bg-gradient-to-r from-amber-500 to-orange-500 bg-clip-text text-3xl font-extrabold tabular-nums text-transparent">
                {{ $averageRating > 0 ? $averageRating.' / 5' : 'No ratings yet' }}
            </p>
        </div>

        @if ($pendingConversations->isNotEmpty())
            <section class="mt-8">
                <h2 class="text-sm font-bold text-slate-800">Waiting for your review</h2>

                <ul class="mt-3 space-y-3">
                    @foreach ($pendingConversations as $conversation)
                        <li class="rounded-2xl bg-white/85 p-5 shadow-md shadow-indigo-600/5 ring-1 ring-white backdrop-blur">
                            <p class="text-sm font-bold text-slate-800">{{ $conversation->title }}</p>
                            <p class="mt-1 text-xs text-slate-500">
                                {{ $conversation->message_count }} messages ·
                                {{ $conversation->last_message_at?->diffForHumans() }}
                            </p>

                            <form method="POST" action="{{ route('reviews.store', $conversation) }}" class="mt-4 space-y-3">
                                @csrf

                                <fieldset>
                                    <legend class="block text-xs font-semibold text-slate-600">
                                        How helpful was Mito? ✦
                                    </legend>
                                    <div class="mt-1.5 flex items-center gap-1">
                                        @for ($star = 1; $star <= 5; $star++)
                                            <label class="cursor-pointer">
                                                <input type="radio" name="rating" value="{{ $star }}"
                                                    class="peer sr-only" @checked($star === 4) required>
                                                <span
                                                    class="block px-0.5 text-3xl text-slate-200 transition hover:scale-110 peer-checked:text-amber-400 hover:text-amber-300"
                                                    aria-label="{{ $star }} star{{ $star === 1 ? '' : 's' }}">★</span>
                                            </label>
                                        @endfor
                                    </div>
                                </fieldset>

                                <label class="flex items-center gap-2 text-sm text-slate-600">
                                    <input type="checkbox" name="was_helpful" value="1" checked
                                        class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-600">
                                    This chat helped me
                                </label>

                                <fieldset>
                                    <legend class="block text-xs font-semibold text-slate-600">What stood out?</legend>
                                    <div class="mt-1.5 flex flex-wrap gap-2">
                                        @foreach (\App\Http\Requests\Review\StoreReviewRequest::TAGS as $tag)
                                            <label class="cursor-pointer">
                                                <input type="checkbox" name="tags[]" value="{{ $tag }}"
                                                    class="peer sr-only">
                                                <span class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-3 py-1.5 text-xs font-medium text-slate-600 ring-1 ring-inset ring-slate-200 transition peer-checked:bg-indigo-600 peer-checked:text-white peer-checked:ring-indigo-600 hover:ring-indigo-300">
                                                    {{ \Illuminate\Support\Str::of(str_replace('_', ' ', $tag))->headline() }}
                                                </span>
                                            </label>
                                        @endforeach
                                    </div>
                                </fieldset>

                                <label for="comment-{{ $conversation->id }}" class="block text-xs font-semibold text-slate-600">
                                    Anything you want to add? (optional)
                                </label>
                                <textarea id="comment-{{ $conversation->id }}" name="comment" rows="3"
                                    placeholder="I felt like it actually listened…"
                                    class="w-full rounded-xl border-0 bg-white px-3.5 py-2.5 text-sm shadow-sm ring-1 ring-inset ring-slate-200 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500"></textarea>

                                <x-button type="submit">Save review</x-button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section class="mt-8">
            <h2 class="text-sm font-bold text-slate-800">Reviews you have left</h2>

            <ul class="mt-3 space-y-3">
                @forelse ($reviews as $review)
                    <li class="card-lift rounded-2xl bg-white/85 p-4 shadow-md shadow-indigo-600/5 ring-1 ring-white backdrop-blur">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <a href="{{ route('chat.show', $review->conversation) }}"
                                class="text-sm font-bold text-slate-800 hover:text-indigo-600">
                                {{ $review->conversation->title }}
                            </a>

                            <div class="flex items-center gap-2">
                                <span class="text-sm font-extrabold text-amber-500">{{ $review->rating }}★</span>
                                <span class="rounded-full px-2 py-0.5 text-[11px] font-medium ring-1 ring-inset {{ $review->sentiment === 'negative'
                                    ? 'bg-rose-50 text-rose-700 ring-rose-600/20'
                                    : ($review->sentiment === 'neutral'
                                        ? 'bg-slate-100 text-slate-700 ring-slate-500/20'
                                        : 'bg-emerald-50 text-emerald-700 ring-emerald-600/20') }}">
                                    {{ $review->sentiment }}
                                </span>
                            </div>
                        </div>

                        @if ($review->comment)
                            <p class="mt-2 text-sm leading-relaxed text-slate-600">{{ $review->comment }}</p>
                        @endif

                        @if ($review->tags)
                            <div class="mt-2 flex flex-wrap gap-1.5">
                                @foreach ($review->tags as $tag)
                                    <span class="rounded-full bg-indigo-50 px-2 py-0.5 text-[11px] font-medium text-indigo-700 ring-1 ring-inset ring-indigo-600/15">
                                        {{ \Illuminate\Support\Str::of(str_replace('_', ' ', $tag))->headline() }}
                                    </span>
                                @endforeach
                            </div>
                        @endif

                        <p class="mt-2 text-xs text-slate-400">{{ $review->created_at->diffForHumans() }}</p>
                    </li>
                @empty
                    <li class="rounded-[1.75rem] border-2 border-dashed border-indigo-200 bg-white/70 p-10 text-center backdrop-blur">
                        <p class="text-sm font-bold text-slate-700">You have not left a review yet.</p>
                        <p class="mt-1 text-xs text-slate-500">After a chat ends, you can rate it here.</p>
                    </li>
                @endforelse
            </ul>

            <div class="mt-5">{{ $reviews->links() }}</div>
        </section>
    </div>
@endsection
