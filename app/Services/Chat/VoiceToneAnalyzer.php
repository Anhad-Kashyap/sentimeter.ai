<?php

namespace App\Services\Chat;

use App\Enums\Emotion;

/**
 * Reads an emotion from how a student sounded while speaking.
 *
 * The browser measures the voice while it records (no audio has to be sent to
 * a third party for this): average loudness, how much the loudness and pitch
 * move, how long the student spoke for, and how often they paused. Those
 * measurements are turned into cues such as "quiet voice" or "fast speech",
 * and the cues vote for the emotions they are typically associated with:
 *
 *  - anger: loud, fast, unsteady volume
 *  - sadness: quiet, slow, flat pitch, long pauses
 *  - anxiety: fast, shaky pitch, hesitation
 *  - happiness: lively pitch, energetic delivery
 *
 * The emotion read from the words is then used as a tie-breaker, because the
 * same quiet, flat voice means something different under "I'm fine" than
 * under "nobody talks to me". This is a heuristic estimate, never a diagnosis,
 * and the reports label it as such.
 */
class VoiceToneAnalyzer
{
    /**
     * Below this, a recording is too short to say anything about its tone.
     */
    private const MIN_DURATION_SECONDS = 1.0;

    /**
     * The winning emotion must reach this score, otherwise the tone is neutral.
     */
    private const MIN_EMOTION_SCORE = 40;

    /**
     * Added when the words point at the same family of feelings as the voice.
     */
    private const WORDS_AGREE_BONUS = 20;

    /**
     * @var array<string, array<string, int>> Cue => emotion => points.
     */
    private const CUE_POINTS = [
        'loud' => ['anger' => 35, 'happiness' => 10],
        'quiet' => ['sadness' => 30],
        'fast' => ['anger' => 15, 'anxiety' => 30, 'happiness' => 10],
        'slow' => ['sadness' => 25],
        'monotone' => ['sadness' => 20],
        'expressive' => ['anger' => 10, 'anxiety' => 20, 'happiness' => 30],
        'hesitant' => ['sadness' => 20, 'anxiety' => 15],
        'unsteady' => ['anger' => 15, 'anxiety' => 15],
    ];

    /**
     * @var array<string, string>
     */
    private const CUE_LABELS = [
        'loud' => 'raised, loud voice',
        'quiet' => 'quiet voice',
        'fast' => 'fast speech',
        'slow' => 'slow speech',
        'monotone' => 'flat, monotone pitch',
        'expressive' => 'lively, varied pitch',
        'hesitant' => 'long pauses and hesitation',
        'unsteady' => 'unsteady volume',
    ];

    /**
     * Read the tone of one spoken turn, or null when there is too little to go on.
     *
     * @param  array<string, mixed>  $features
     */
    public function analyze(array $features, string $transcript, Emotion $wordsEmotion): ?VoiceTone
    {
        $measured = $this->measurements($features, $transcript);

        if ($measured === null) {
            return null;
        }

        $cues = $this->cues($measured);
        $scores = ['anger' => 0, 'sadness' => 0, 'anxiety' => 0, 'happiness' => 0];

        foreach ($cues as $cue) {
            foreach (self::CUE_POINTS[$cue] as $family => $points) {
                $scores[$family] += $points;
            }
        }

        $wordsFamily = $this->familyOf($wordsEmotion);

        if ($wordsFamily !== null && $scores[$wordsFamily] > 0) {
            $scores[$wordsFamily] += self::WORDS_AGREE_BONUS;
        }

        arsort($scores);
        $family = (string) array_key_first($scores);
        $score = min(100, $scores[$family]);

        $labels = array_map(static fn (string $cue): string => self::CUE_LABELS[$cue], $cues);

        if ($score < self::MIN_EMOTION_SCORE) {
            return new VoiceTone(Emotion::Neutral, 100 - $score, $labels, $measured);
        }

        return new VoiceTone($this->emotionFor($family, $wordsEmotion), $score, $labels, $measured);
    }

    /**
     * Clean the browser's numbers and derive speaking pace from the transcript.
     *
     * @param  array<string, mixed>  $features
     * @return array<string, float|int>|null
     */
    private function measurements(array $features, string $transcript): ?array
    {
        $duration = (float) ($features['duration_seconds'] ?? 0);

        if ($duration < self::MIN_DURATION_SECONDS) {
            return null;
        }

        $speechRatio = $this->unit($features['speech_ratio'] ?? 1);
        $speakingMinutes = max($duration * max($speechRatio, 0.1), 1) / 60;
        $words = count(preg_split('/\s+/u', trim($transcript), -1, PREG_SPLIT_NO_EMPTY) ?: []);

        return [
            'duration_seconds' => round($duration, 1),
            'speech_ratio' => round($speechRatio, 2),
            'pause_count' => max(0, (int) ($features['pause_count'] ?? 0)),
            'pauses_per_minute' => round(max(0, (int) ($features['pause_count'] ?? 0)) / ($duration / 60), 1),
            'loudness' => round($this->unit($features['loudness'] ?? 0.6), 2),
            'loudness_variability' => round($this->unit($features['loudness_variability'] ?? 0), 2),
            'pitch_hz' => round(max(0, (float) ($features['pitch_hz'] ?? 0)), 1),
            'pitch_variability' => round($this->unit($features['pitch_variability'] ?? 0), 2),
            'words_per_minute' => (int) round($words / $speakingMinutes),
        ];
    }

    /**
     * @param  array<string, float|int>  $measured
     * @return list<string>
     */
    private function cues(array $measured): array
    {
        $hasPitch = $measured['pitch_hz'] > 0;

        return array_keys(array_filter([
            'loud' => $measured['loudness'] >= 0.78,
            'quiet' => $measured['loudness'] <= 0.45,
            'fast' => $measured['words_per_minute'] >= 180,
            'slow' => $measured['words_per_minute'] > 0 && $measured['words_per_minute'] <= 95,
            'monotone' => $hasPitch && $measured['pitch_variability'] <= 0.08,
            'expressive' => $hasPitch && $measured['pitch_variability'] >= 0.3,
            'hesitant' => $measured['pauses_per_minute'] >= 10 || $measured['speech_ratio'] <= 0.4,
            'unsteady' => $measured['loudness_variability'] >= 0.25,
        ]));
    }

    private function familyOf(Emotion $emotion): ?string
    {
        return match ($emotion) {
            Emotion::Anger => 'anger',
            Emotion::Sadness, Emotion::Depression, Emotion::Loneliness, Emotion::Shame => 'sadness',
            Emotion::Anxiety, Emotion::Fear, Emotion::Stress => 'anxiety',
            Emotion::Happiness, Emotion::Hope, Emotion::Gratitude => 'happiness',
            Emotion::Neutral => null,
        };
    }

    /**
     * When the words already name a specific feeling in the same family (say
     * "scared" for an anxious-sounding voice), that more precise label is kept.
     */
    private function emotionFor(string $family, Emotion $wordsEmotion): Emotion
    {
        if ($this->familyOf($wordsEmotion) === $family) {
            return $wordsEmotion;
        }

        return match ($family) {
            'anger' => Emotion::Anger,
            'sadness' => Emotion::Sadness,
            'anxiety' => Emotion::Anxiety,
            default => Emotion::Happiness,
        };
    }

    private function unit(mixed $value): float
    {
        return max(0.0, min(1.0, (float) $value));
    }
}
