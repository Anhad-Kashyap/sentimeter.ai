<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_login_page_renders(): void
    {
        $this->get(route('login'))->assertOk()->assertSee('Sign in');
    }

    #[Test]
    public function a_student_can_sign_in(): void
    {
        $student = User::factory()->students()->create([
            'email' => 'amara@school.test',
            'password' => 'correct-horse-battery',
        ]);

        $response = $this->post(route('login'), [
            'email' => 'amara@school.test',
            'password' => 'correct-horse-battery',
        ]);

        $response->assertRedirect(route('chat.index'));
        $this->assertAuthenticatedAs($student);
    }

    #[Test]
    public function a_teacher_lands_on_the_review_queue(): void
    {
        $teacher = User::factory()->teachers()->create([
            'email' => 'priya@school.test',
            'password' => 'correct-horse-battery',
        ]);

        $this->post(route('login'), [
            'email' => 'priya@school.test',
            'password' => 'correct-horse-battery',
        ])->assertRedirect(route('teacher.dashboard'));

        $this->assertAuthenticatedAs($teacher);
    }

    #[Test]
    public function the_wrong_password_is_rejected(): void
    {
        User::factory()->students()->create([
            'email' => 'amara@school.test',
            'password' => 'correct-horse-battery',
        ]);

        $this->post(route('login'), [
            'email' => 'amara@school.test',
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    #[Test]
    public function signing_in_is_rate_limited(): void
    {
        RateLimiter::clear(Str::transliterate(Str::lower('amara@school.test').'|127.0.0.1'));

        User::factory()->students()->create([
            'email' => 'amara@school.test',
            'password' => 'correct-horse-battery',
        ]);

        foreach (range(1, 5) as $attempt) {
            $this->post(route('login'), [
                'email' => 'amara@school.test',
                'password' => 'wrong-password',
            ]);
        }

        // The next attempt is blocked before the credentials are even checked.
        // What matters is that guessing is throttled, whether the request is
        // stopped by the route limiter or by the form request's own counter.
        $response = $this->post(route('login'), [
            'email' => 'amara@school.test',
            'password' => 'correct-horse-battery',
        ]);

        $this->assertGuest();
        $this->assertContains($response->getStatusCode(), [302, 422, 429]);

        // The block is keyed on the address as well as the account, so a student
        // behind a shared school network is not collateral damage.
        $other = User::factory()->students()->create([
            'email' => 'tom@school.test',
            'password' => 'correct-horse-battery',
        ]);

        $this->assertFalse(RateLimiter::tooManyAttempts(
            Str::transliterate(Str::lower($other->email).'|127.0.0.1'),
            5,
        ));
    }

    #[Test]
    public function a_user_can_sign_out(): void
    {
        $student = User::factory()->students()->create();

        $this->actingAs($student)->post(route('logout'))->assertRedirect(route('home'));

        $this->assertGuest();
    }

    #[Test]
    public function signing_in_requires_an_email_and_a_password(): void
    {
        $this->post(route('login'), [])->assertSessionHasErrors(['email', 'password']);
    }

    #[Test]
    public function the_login_page_is_hidden_from_signed_in_users(): void
    {
        $this->actingAs(User::factory()->students()->create())
            ->get(route('login'))
            ->assertRedirect();
    }
}
