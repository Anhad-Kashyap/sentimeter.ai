<?php

namespace Tests\Unit;

use App\Enums\BullyCategory;
use App\Enums\Emotion;
use App\Services\Chat\LexiconScanner;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class LexiconScannerTest extends TestCase
{
    /**
     * Mirrors `config('sentimeter.risk.flag_score')`, the default threshold.
     */
    private const FLAG_SCORE = 30;

    private LexiconScanner $scanner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->scanner = new LexiconScanner;
    }

    #[Test]
    public function plain_text_reads_as_neutral(): void
    {
        $signal = $this->scanner->scan('The maths test went fine, I got most of it right.');

        $this->assertSame(Emotion::Neutral, $signal->emotion);
        $this->assertSame(0, $signal->riskScore);
        $this->assertSame([], $signal->flags);
        $this->assertFalse($signal->needsCrisisSupport);
    }

    #[Test]
    public function empty_text_reads_as_neutral(): void
    {
        $this->assertSame(Emotion::Neutral, $this->scanner->scan('   ')->emotion);
    }

    #[Test]
    public function it_finds_the_dominant_emotion(): void
    {
        $signal = $this->scanner->scan('I am so sad and I feel alone, nobody cares about me.');

        $this->assertSame(Emotion::Sadness, $signal->emotion);
        $this->assertTrue($signal->emotion->needsAttention());
        $this->assertTrue($signal->isConcerning(self::FLAG_SCORE));
    }

    #[Test]
    public function it_is_case_insensitive(): void
    {
        $this->assertSame(Emotion::Sadness, $this->scanner->scan('I AM SO SAD ABOUT IT')->emotion);
    }

    #[Test]
    public function it_flags_name_calling(): void
    {
        $signal = $this->scanner->scan('They called me a stupid idiot in front of everyone.');

        $this->assertTrue($signal->hasFlag(BullyCategory::NameCalling));
        $this->assertGreaterThanOrEqual(self::FLAG_SCORE, $signal->riskScore);
    }

    #[Test]
    public function a_single_clear_threat_clears_the_flag_threshold(): void
    {
        $signal = $this->scanner->scan('He said he would wait after school and beat me up.');

        $this->assertTrue($signal->hasFlag(BullyCategory::Threats));
        $this->assertGreaterThanOrEqual(self::FLAG_SCORE, $signal->riskScore);
        $this->assertTrue($signal->isConcerning(self::FLAG_SCORE));
    }

    #[Test]
    public function it_raises_crisis_support_for_self_harm_language(): void
    {
        $signal = $this->scanner->scan('Sometimes I think everyone would be better off if I just ended my life.');

        $this->assertTrue($signal->needsCrisisSupport);
        $this->assertTrue($signal->hasFlag(BullyCategory::SelfHarmIdeation));
        $this->assertTrue($signal->hasFlag(BullyCategory::SelfHarmIdeation));
    }

    #[Test]
    public function repeated_categories_raise_the_score(): void
    {
        $one = $this->scanner->scan('They called me a loser.');
        $many = $this->scanner->scan('They called me a loser, a freak, and a worthless idiot.');

        $this->assertGreaterThan($one->riskScore, $many->riskScore);
    }

    #[Test]
    public function the_score_never_exceeds_one_hundred(): void
    {
        $signal = $this->scanner->scan(
            'stupid idiot loser freak ugly worthless disgusting monkey pig trash garbage moron '
            .'shut up hate you nobody likes you ill get you wait after school beat me up '
            .'no one wants you not invited'
        );

        $this->assertLessThanOrEqual(100, $signal->riskScore);
    }

    #[Test]
    public function it_reports_which_phrases_matched(): void
    {
        $signal = $this->scanner->scan('they call me names every day and it makes me so angry');

        $this->assertContains('angry', $signal->matchedPhrases);
    }

    #[Test]
    public function a_student_describing_a_failing_exam_is_not_a_bullying_flag(): void
    {
        $signal = $this->scanner->scan('I failed my maths exam and I am so disappointed about it.');

        $this->assertSame([], $signal->flags);
        $this->assertSame(0, $signal->riskScore);
    }
}
