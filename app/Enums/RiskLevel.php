<?php

namespace App\Enums;

/**
 * How urgent a chat is for a human reviewer.
 *
 * The thresholds live in `config('sentimeter.risk.risk_thresholds')`; this enum
 * only holds the ordering and the presentation label.
 */
enum RiskLevel: string
{
    case Low = 'low';
    case Moderate = 'moderate';
    case High = 'high';
    case Critical = 'critical';

    public function label(): string
    {
        return match ($this) {
            self::Low => 'Low',
            self::Moderate => 'Moderate',
            self::High => 'High',
            self::Critical => 'Critical',
        };
    }

    /**
     * Tailwind classes for the risk chip used across the dashboard and reports.
     */
    public function badgeClasses(): string
    {
        return match ($this) {
            self::Low => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
            self::Moderate => 'bg-amber-50 text-amber-800 ring-amber-600/20',
            self::High => 'bg-orange-50 text-orange-800 ring-orange-600/20',
            self::Critical => 'bg-rose-50 text-rose-800 ring-rose-600/20',
        };
    }

    /**
     * @param  int  $bullyScore  0-100 bullying score from the analysis.
     */
    public static function fromScore(int $bullyScore): self
    {
        $thresholds = config('sentimeter.risk.risk_thresholds');

        return match (true) {
            $bullyScore >= $thresholds['critical'] => self::Critical,
            $bullyScore >= $thresholds['high'] => self::High,
            $bullyScore >= $thresholds['moderate'] => self::Moderate,
            default => self::Low,
        };
    }

    public function needsHumanAttention(): bool
    {
        return $this !== self::Low;
    }
}
