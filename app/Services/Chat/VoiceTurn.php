<?php

namespace App\Services\Chat;

/**
 * Provenance for a turn that was spoken rather than typed.
 *
 * Speech is recognised in the browser, so the server receives the transcript,
 * the recogniser's own confidence, and the voice measurements (loudness, pitch,
 * pace, pauses) taken while the student spoke.
 */
final readonly class VoiceTurn
{
    public function __construct(
        public string $transcript,
        public ?float $confidence = null,
        public ?string $locale = null,
        /** @var array<string, float|int> */
        public array $features = [],
    ) {}

    /**
     * A weak recognition score is still usable, but the analysis is told to
     * weigh it down rather than treat garbled speech as a finding.
     */
    public function isLowConfidence(): bool
    {
        return $this->confidence !== null && $this->confidence < 0.5;
    }
}
