<?php

namespace App\Models;

use Database\Factories\ReviewFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'conversation_id',
    'user_id',
    'rating',
    'was_helpful',
    'sentiment',
    'comment',
    'tags',
    'reviewed_at',
])]
class Review extends Model
{
    /** @use HasFactory<ReviewFactory> */
    use HasFactory;

    /**
     * How the student felt about the exchange the review describes.
     */
    public const SENTIMENTS = ['positive', 'neutral', 'negative'];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'was_helpful' => 'boolean',
            'tags' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    #[Scope]
    protected function negative(Builder $query): Builder
    {
        return $query->where('sentiment', 'negative');
    }

    #[Scope]
    protected function rated(Builder $query, int $atLeast): Builder
    {
        return $query->where('rating', '<=', $atLeast);
    }
}
