<?php

namespace App\Http\Controllers\Review;

use App\Http\Controllers\Controller;
use App\Http\Requests\Review\StoreReviewRequest;
use App\Models\Conversation;
use App\Models\Review;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReviewController extends Controller
{
    /**
     * Every review this student has left, newest first.
     */
    public function index(Request $request): View
    {
        $reviews = Review::query()
            ->whereBelongsTo($request->user())
            ->with('conversation.latestAnalysis')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(10);

        return view('reviews.index', [
            'reviews' => $reviews,
            'averageRating' => round((float) Review::whereBelongsTo($request->user())->avg('rating'), 1),
            'pendingConversations' => Conversation::query()
                ->whereBelongsTo($request->user())
                ->closed()
                ->whereDoesntHave('review')
                ->whereHas('messages', fn ($query) => $query->where('role', 'student'))
                ->orderByDesc('last_message_at')
                ->orderByDesc('id')
                ->limit(5)
                ->get(),
        ]);
    }

    /**
     * Leave or edit the review for one conversation.
     */
    public function store(StoreReviewRequest $request, Conversation $conversation): RedirectResponse
    {
        Review::updateOrCreate(
            ['conversation_id' => $conversation->getKey()],
            [
                'user_id' => $request->user()->getKey(),
                'rating' => (int) $request->integer('rating'),
                'was_helpful' => $request->wasHelpful(),
                'sentiment' => $request->sentiment(),
                'comment' => $request->string('comment')->toString() ?: null,
                'tags' => $request->array('tags', []),
                'reviewed_at' => now(),
            ],
        );

        return back()->with('status', 'Thanks — your review has been saved.');
    }
}
