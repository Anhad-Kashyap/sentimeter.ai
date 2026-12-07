<?php

namespace App\Http\Requests\Chat;

use App\Models\Conversation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EndConversationRequest extends FormRequest
{
    /**
     * Where the chat stopped. The browser sends `idle` from its own timer,
     * `manual` from the End chat button, and `browser_closed` from the beacon
     * fired on page unload.
     */
    public const SOURCES = ['manual', 'idle', 'browser_closed'];

    public function authorize(): bool
    {
        $conversation = $this->route('conversation');

        return $conversation !== null
            && $this->user()?->can('report', $conversation) === true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'source' => ['sometimes', 'string', Rule::in(self::SOURCES)],
        ];
    }

    /**
     * The conversation trigger matching the reported source.
     */
    public function conversationTrigger(): string
    {
        return match ($this->string('source')->toString()) {
            'idle' => Conversation::TRIGGER_IDLE,
            'browser_closed' => Conversation::TRIGGER_BROWSER_CLOSED,
            default => Conversation::TRIGGER_MANUAL,
        };
    }
}
