<?php

namespace App\Enums;

/**
 * Progress of the emotion and bullying analysis for one conversation.
 */
enum AnalysisStatus: string
{
    case Pending = 'pending';
    case Analyzing = 'analyzing';
    case Completed = 'completed';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Waiting to analyse',
            self::Analyzing => 'Analysing',
            self::Completed => 'Analysed',
            self::Failed => 'Analysis failed',
        };
    }

    public function isFinished(): bool
    {
        return in_array($this, [self::Completed, self::Failed], true);
    }
}
