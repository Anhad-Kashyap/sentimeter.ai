<?php

namespace Tests\Feature;

use App\Mail\TestMailMessage;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SendTestMailTest extends TestCase
{
    #[Test]
    public function it_sends_a_test_email_to_the_given_address(): void
    {
        Mail::fake();

        $this->artisan('mail:test', ['email' => 'me@example.com'])
            ->assertSuccessful();

        Mail::assertSent(TestMailMessage::class, fn (TestMailMessage $mail): bool => $mail->hasTo('me@example.com'));
    }

    #[Test]
    public function it_rejects_an_invalid_address(): void
    {
        Mail::fake();

        $this->artisan('mail:test', ['email' => 'not-an-email'])
            ->assertFailed();

        Mail::assertNothingSent();
    }
}
