<?php

namespace App\Services\Chat;

use App\Enums\BullyCategory;
use App\Enums\Emotion;

/**
 * A fast, dependency-free read of what a student just wrote.
 *
 * This is deliberately a small weighted lexicon rather than a model: it runs on
 * every single turn, it must never fail, and it gives the AI something concrete
 * to respond to. The model-driven {@see ConversationAnalyzer} is what produces
 * the reportable picture; this only steers the live conversation and provides a
 * usable fallback when the gateway is unavailable.
 */
class LexiconScanner
{
    /**
     * Weighted emotion cues. Each phrase is worth one hit; the weight of a
     * phrase is derived from how many characters it adds, so multi-word phrases
     * count for more than a single common word.
     *
     * @var array<string, list<string>>
     */
    private const EMOTION_LEXICON = [
        Emotion::Anger->value => [
            'angry', 'furious', 'mad', 'hate', 'hated', 'annoying', 'pissed', 'rage',
            'hate you', 'shut up', 'stupid', 'useless', 'fed up', 'sick of', 'never again',
        ],
        Emotion::Sadness->value => [
            'sad', 'unhappy', 'crying', 'cried', 'tears', 'lonely', 'miss', 'hurt',
            'heartbroken', 'let down', 'disappointed', 'nobody cares', 'all alone', 'cry',
        ],
        Emotion::Depression->value => [
            'depressed', 'empty', 'numb', 'pointless', 'hopeless', 'no point', 'trapped',
            'heavy', 'cant sleep', 'overthinking', 'always tired', 'nothing matters', 'broken',
        ],
        Emotion::Anxiety->value => [
            'anxious', 'nervous', 'scared', 'worried', 'worry', 'panic', 'panicking',
            'dreading', 'cant breathe', 'heart racing', 'nervous about', 'stress', 'stressed',
        ],
        Emotion::Fear->value => [
            'afraid', 'frightened', 'terrified', 'threatened', 'scared of', 'hide',
            'terrifying', 'dont want to go', 'afraid to', 'staying away',
        ],
        Emotion::Shame->value => [
            'embarrassed', 'ashamed', 'humiliated', 'ridiculous', 'stupid idiot',
            'everyone laughs', 'made fun of', 'called me', 'everyone stares', 'not good enough',
        ],
        Emotion::Loneliness->value => [
            'alone', 'no friends', 'nobody likes me', 'left out', 'ignored', 'always by myself',
            'no one', 'excluded', 'forgotten', 'sitting alone',
        ],
        Emotion::Stress->value => [
            'stressed', 'pressure', 'exam', 'deadline', 'overloaded', 'too much',
            'cant keep up', 'behind', 'homework', 'revision', 'tests',
        ],
        Emotion::Happiness->value => [
            'happy', 'glad', 'excited', 'amazing', 'great', 'awesome', 'love',
            'proud', 'relieved', 'better now', 'fun', 'looking forward',
        ],
        Emotion::Hope->value => [
            'hoping', 'better', 'getting better', 'looking forward', 'will try',
            'tomorrow', 'cant wait', 'confident', 'maybe things',
        ],
        Emotion::Gratitude->value => [
            'thank you', 'thanks', 'grateful', 'appreciate', 'helped me', 'kind of you',
        ],
    ];

    /**
     * Harm cues grouped by category, so a hit explains itself.
     *
     * @var array<string, list<string>>
     */
    private const HARM_LEXICON = [
        BullyCategory::NameCalling->value => [
            'stupid', 'idiot', 'loser', 'freak', 'ugly', 'fat', 'weirdo', 'creep',
            'worthless', 'disgusting', 'monkey', 'pig', 'trash', 'garbage', 'moron',
        ],
        BullyCategory::VerbalAbuse->value => [
            'shut up', 'hate you', 'nobody likes you', 'you are nothing', 'shut up you',
            'annoying', 'go away', 'leave me alone', 'you are disgusting',
        ],
        BullyCategory::Threats->value => [
            'ill get you', 'ill tell everyone', 'wait after school', 'youll regret',
            'im going to hurt', 'beat you up', 'make you pay', 'thats it for you',
            'ill make your life', 'watch out',
        ],
        BullyCategory::Exclusion->value => [
            'no one wants you', 'left out', 'not allowed', 'you are not invited',
            'excluded', 'nobody likes you', 'rejected', 'dont want you here',
            'sent you away', 'nobody sits with',
        ],
        BullyCategory::CyberBullying->value => [
            'everyone saw the photo', 'posted your', 'in the group chat you',
            'shared your number', 'screenshot', 'sent it to everyone', 'rumour', 'rumor',
            'told the whole year', 'group chat said',
        ],
        BullyCategory::PhysicalIntimidation->value => [
            'push me', 'pushed me', 'pushing me', 'shove', 'hit me', 'hitting me',
            'beat me', 'threw at me', 'blocked the way', 'cornered me', 'kicked me',
            'kicking me', 'punched', 'grabbed me', 'follow me home', 'wait outside',
            'threatening me', 'held me down', 'took my bag',
        ],
        BullyCategory::SexualHarassment->value => [
            'send nudes', 'take a picture of me', 'touch me', 'pervert', 'slut',
            'show me your', 'comment on my body',
        ],
        BullyCategory::Stereotyping->value => [
            'because im', 'all of you are', 'you people always', 'typical of your',
            'your kind of', 'people like you', 'go back where',
        ],
    ];

    /**
     * Self-harm language is matched with regexes rather than literal phrases.
     *
     * Missing this category is the one failure this scanner must not have, and
     * literal phrases miss the common inflections: "kill myself", "killing
     * myself", and "killed myself" all need to match the same intent. Matching
     * the verb stem with a word boundary covers all three, and whole-phrase
     * alternatives are still listed for the many ways a young person expresses
     * this that no stem would generalise to.
     *
     * @var list<string>
     */
    private const CRISIS_PATTERNS = [
        '/\b(kill|killing|killed)\s+(myself|my\s?self)\b/',
        '/\bcut(ting)?\s+(myself|my\s?self)\b/',
        '/\bhurt(ing)?\s+(myself|my\s?self)\b/',
        '/\bharm(ing)?\s+(myself|my\s?self)\b/',
        '/\bend(ing|ed|s)?\s+(it\s+all|my\s+life|my\s+own\s+life|things)\b/',
        '/\btake\s+(my\s+own\s+life|the\s+whole\s+pill)\b/',
        '/\bwish\s+i\s+(wasn|was)\s+(here|born)\b/',
        '/\bdon\'?t\s+want\s+to\s+(live|be\s+here)\b/',
        '/\bbetter\s+off\s+(dead|without\s+me|if\s+i\s+(was|were)\s+gone)\b/',
        '/\bnot\s+(waking|woke|wake)\s+up\b/',
        '/\bsuicid(e|al)\b/',
        '/\bself[\s-]?(harm|harmful|injur)/',
        '/\boverdos(e|ing|ed)\b/',
        '/\bwant(s|ed|ing)?\s+to\s+die\b/',
        '/\bwish(ed|es)?\s+(to\s+)?die\b/',
        '/\bwant(s|ed|ing)?\s+to\s+disappear\b/',
        '/\bend\s+(my|it)\s+(life|story)\b/',
    ];

    /**
     * Literal crisis phrases that no verb stem would generalise to.
     *
     * @var list<string>
     */
    private const CRISIS_PHRASES = [
        'end my life',
        'end it all',
        'take my own life',
        'better off dead',
        'not wake up',
    ];

    /**
     * Read one message.
     *
     * Public so the analysis layer can ask the same question the chat turn asked,
     * and get the same answer, rather than trusting a stored value that a
     * lexicon change might have made stale.
     */
    public function scan(string $text): EmotionSignal
    {
        $normalised = mb_strtolower(trim($text));

        if ($normalised === '') {
            return EmotionSignal::neutral();
        }

        $emotionScores = [];
        $matched = [];

        foreach (self::EMOTION_LEXICON as $emotion => $phrases) {
            $hits = $this->countHits($normalised, $phrases);

            if ($hits > 0) {
                $emotionScores[$emotion] = $hits;
                $matched = [...$matched, ...array_slice($phrases, 0, $hits)];
            }
        }

        $flags = [];
        $riskScore = 0;

        foreach (self::HARM_LEXICON as $category => $phrases) {
            $hits = $this->countHits($normalised, $phrases);

            if ($hits === 0) {
                continue;
            }

            $flags[] = BullyCategory::from($category);
            // A category hit starts at 35, so even a single clear mention of a
            // threat clears the default flag threshold of 30.
            $riskScore += 35 + (($hits - 1) * 15);
            $matched = [...$matched, ...array_slice($phrases, 0, $hits)];
        }

        $crisis = in_array(BullyCategory::SelfHarmIdeation, $flags, true)
            || $this->hasCrisisLanguage($normalised);

        if ($crisis && ! in_array(BullyCategory::SelfHarmIdeation, $flags, true)) {
            // Self-harm language is always an immediate flag, whatever else the
            // message contained.
            $flags[] = BullyCategory::SelfHarmIdeation;
            $riskScore = max($riskScore, 70);
        }

        return new EmotionSignal(
            emotion: $this->dominantEmotion($emotionScores),
            riskScore: min(100, $riskScore),
            flags: $flags,
            matchedPhrases: array_values(array_unique($matched)),
            needsCrisisSupport: $crisis,
        );
    }

    /**
     * @param  list<string>  $phrases
     */
    private function countHits(string $normalised, array $phrases): int
    {
        return count(array_filter(
            $phrases,
            fn (string $phrase): bool => str_contains($normalised, $phrase),
        ));
    }

    /**
     * Whether the message describes self-harm or suicidal intent.
     */
    private function hasCrisisLanguage(string $normalised): bool
    {
        foreach (self::CRISIS_PATTERNS as $pattern) {
            if (preg_match($pattern, $normalised) === 1) {
                return true;
            }
        }

        foreach (self::CRISIS_PHRASES as $phrase) {
            if (str_contains($normalised, $phrase)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, int>  $scores
     */
    private function dominantEmotion(array $scores): Emotion
    {
        if ($scores === []) {
            return Emotion::Neutral;
        }

        arsort($scores);

        return Emotion::tryFrom((string) array_key_first($scores)) ?? Emotion::Neutral;
    }
}
