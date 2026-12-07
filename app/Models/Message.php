<?php

namespace App\Models;

use App\Enums\Emotion;
use App\Enums\MessageRole;
use App\Services\Chat\VoiceTone;
use Database\Factories\MessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'conversation_id',
    'role',
    'content',
    'is_voice',
    'voice_confidence',
    'voice_locale',
    'voice_audio_path',
    'voice_audio_mime',
    'voice_audio_size',
    'voice_features',
    'voice_emotion',
    'voice_emotion_score',
    'voice_cues',
    'emotion',
    'risk_score',
    'risk_flags',
])]
class Message extends Model
{
    /** @use HasFactory<MessageFactory> */
    use HasFactory;

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    protected function casts(): array
    {
        return [
            'role' => MessageRole::class,
            'is_voice' => 'boolean',
            'voice_confidence' => 'float',
            'voice_features' => 'array',
            'voice_emotion' => Emotion::class,
            'voice_emotion_score' => 'integer',
            'voice_cues' => 'array',
            'emotion' => Emotion::class,
            'risk_score' => 'integer',
            'risk_flags' => 'array',
        ];
    }

    #[Scope]
    protected function authoredByStudent(Builder $query): Builder
    {
        return $query->where('role', MessageRole::Student);
    }

    #[Scope]
    protected function voiced(Builder $query): Builder
    {
        return $query->where('is_voice', true);
    }

    public function isStudentAuthored(): bool
    {
        return $this->role->isStudentAuthored();
    }

    public function hasVoiceAudio(): bool
    {
        return $this->is_voice && filled($this->voice_audio_path);
    }

    public function hasVoiceTone(): bool
    {
        return $this->is_voice && $this->voice_emotion !== null;
    }

    /**
     * How the student sounded, e.g. "sounded Sadness (70/100) — quiet voice".
     */
    public function voiceToneSummary(): ?string
    {
        if (! $this->hasVoiceTone()) {
            return null;
        }

        return (new VoiceTone(
            emotion: $this->voice_emotion,
            score: (int) $this->voice_emotion_score,
            cues: $this->voice_cues ?? [],
        ))->describe();
    }

    /**
     * Normalised transcript line for the chat model.
     *
     * @return array{role: string, content: string}
     */
    public function toTranscriptEntry(): array
    {
        return [
            'role' => $this->role === MessageRole::Assistant ? 'assistant' : 'user',
            'content' => $this->content,
        ];
    }
}
