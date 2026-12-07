<?php

namespace App\Console\Commands;

use App\Mail\TestMailMessage;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

#[Signature('mail:test {email : Where to send the test email} {--mailer= : Mailer to use (defaults to MAIL_MAILER)}')]
#[Description('Send a test email through the configured mailer (e.g. Brevo SMTP) to prove delivery works.')]
class SendTestMail extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $email = (string) $this->argument('email');

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error("\"{$email}\" does not look like a valid email address.");

            return self::INVALID;
        }

        $mailer = (string) ($this->option('mailer') ?: config('mail.default'));

        $this->info("Sending a test email to {$email} via the [{$mailer}] mailer…");

        try {
            Mail::mailer($mailer)->to($email)->send(new TestMailMessage);
        } catch (Throwable $exception) {
            $this->error('Sending failed: '.$exception->getMessage());
            $this->line('Most common Brevo fixes: MAIL_USERNAME is your Brevo login email, MAIL_PASSWORD is the SMTP key from SMTP & API (not your account password), and MAIL_FROM_ADDRESS is verified under Senders, Domains & Dedicated IPs.');

            return self::FAILURE;
        }

        $this->info('Sent. If it does not arrive, check spam, then Brevo → Logs.');

        return self::SUCCESS;
    }
}
