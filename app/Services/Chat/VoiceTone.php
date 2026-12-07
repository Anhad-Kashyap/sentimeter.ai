<?php

namespace App\Services\Chat;

use App\Enums\Emotion;

/**
 * How a spoken turn sounded, as opposed to what it said.
 *
 * Produced by {@see VoiceToneAnalyzer} from the loudness, pitch, pace and
 * pauses the browser measured while the student was speaking. It is an
 * estimate, so it is shown next to the words rather than replacing them.
 */
final readonly class VoiceTone
{
    /**
     * @param  list<string>  $cues  Plain-English observations, e.g. "quiet voice".
     * @param  array<string, float|int>  $features  The measurements the tone was read from.
     */
    public function __construct(
        public Emotion $emotion,
        public int $score,
        public array $cues = [],
        public array $features = [],
    ) {}

    /**
     * One line for prompts, emails and the teacher transcript.
     */
    public function describe(): string
    {
        $line = "sounded {$this->emotion->label()} ({$this->score}/100)";

        return $this->cues === [] ? $line : $line.' — '.implode(', ', $this->cues);
    }
}
