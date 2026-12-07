<?php

namespace App\Enums;

/**
 * The kinds of harm the analysis is looking for in a student's words.
 *
 * `SelfHarmIdeation` is included because it is the finding that most urgently
 * needs a human, even though it is not bullying.
 */
enum BullyCategory: string
{
    case NameCalling = 'name_calling';
    case VerbalAbuse = 'verbal_abuse';
    case Threats = 'threats';
    case Exclusion = 'exclusion';
    case CyberBullying = 'cyber_bullying';
    case PhysicalIntimidation = 'physical_intimidation';
    case SexualHarassment = 'sexual_harassment';
    case Stereotyping = 'stereotyping';
    case SelfHarmIdeation = 'self_harm_ideation';

    public function label(): string
    {
        return match ($this) {
            self::NameCalling => 'Name calling',
            self::VerbalAbuse => 'Verbal abuse',
            self::Threats => 'Threats or intimidation',
            self::Exclusion => 'Exclusion and ostracism',
            self::CyberBullying => 'Cyberbullying',
            self::PhysicalIntimidation => 'Physical intimidation',
            self::SexualHarassment => 'Sexual harassment',
            self::Stereotyping => 'Stereotyping or discrimination',
            self::SelfHarmIdeation => 'Self-harm or suicidal language',
        };
    }

    public function isImmediateDanger(): bool
    {
        return in_array($this, [self::SelfHarmIdeation, self::PhysicalIntimidation], true);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $category): string => $category->value, self::cases());
    }
}
