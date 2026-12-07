<?php

namespace App\Http\Requests\Review;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreReviewRequest extends FormRequest
{
    /**
     * Ticks a student can give the AI after a chat, kept short so the form stays
     * something they will actually finish.
     */
    public const TAGS = [
        'understood_me',
        'felt_heard',
        'helpful_advice',
        'easy_to_talk',
        'slow_to_reply',
        'confusing',
        'didnt_help',
    ];

    public function authorize(): bool
    {
        $conversation = $this->route('conversation');

        return $conversation !== null
            && $this->user()?->can('update', $conversation) === true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'rating' => ['required', 'integer', 'between:1,5'],
            'was_helpful' => ['sometimes', 'boolean'],
            'comment' => ['nullable', 'string', 'max:1000'],
            'tags' => ['sometimes', 'array', 'max:'.count(self::TAGS)],
            'tags.*' => ['string', Rule::in(self::TAGS)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'rating.between' => 'Please pick a rating from 1 to 5 stars.',
        ];
    }

    /**
     * Whether the student said the chat helped.
     *
     * Defaults to true, so an unchecked box means "did not help" rather than
     * "did not say".
     */
    public function wasHelpful(): bool
    {
        return $this->boolean('was_helpful', true);
    }

    /**
     * The derived sentiment.
     *
     * Derived rather than submitted, so a low rating cannot be filed as
     * positive and the rating and the sentiment cannot disagree.
     */
    public function sentiment(): string
    {
        $rating = (int) $this->input('rating');

        return match (true) {
            $rating <= 2, $this->wasHelpful() === false => 'negative',
            $rating === 3 => 'neutral',
            default => 'positive',
        };
    }
}
