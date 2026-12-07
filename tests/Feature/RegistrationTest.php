<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_registration_page_renders(): void
    {
        $this->get(route('register'))
            ->assertOk()
            ->assertSee('Create an account');
    }

    #[Test]
    public function a_student_can_register_and_is_signed_in(): void
    {
        $response = $this->post(route('register'), [
            'name' => 'Amara Osei',
            'email' => 'amara@school.test',
            'password' => 'a-long-enough-password',
            'password_confirmation' => 'a-long-enough-password',
            'role' => UserRole::Student->value,
            'guardian_email' => 'guardian@school.test',
        ]);

        $response->assertRedirect(route('chat.index'));

        $student = User::query()->where('email', 'amara@school.test')->sole();

        $this->assertAuthenticatedAs($student);
        $this->assertSame(UserRole::Student, $student->role);
        $this->assertFalse($student->isTeacher());
        $this->assertNull($student->subject);
        $this->assertSame('guardian@school.test', $student->guardian_email);
    }

    #[Test]
    public function a_teacher_can_register(): void
    {
        $this->post(route('register'), [
            'name' => 'Priya Raman',
            'email' => 'priya@school.test',
            'password' => 'a-long-enough-password',
            'password_confirmation' => 'a-long-enough-password',
            'role' => UserRole::Teacher->value,
        ])->assertRedirect(route('chat.index'));

        $teacher = User::query()->where('email', 'priya@school.test')->sole();

        $this->assertSame(UserRole::Teacher, $teacher->role);
        $this->assertTrue($teacher->canReviewChats());
        $this->assertNull($teacher->grade_level);
    }

    #[Test]
    public function a_student_must_supply_a_parent_or_school_email(): void
    {
        $this->post(route('register'), [
            'name' => 'Amara Osei',
            'email' => 'amara@school.test',
            'password' => 'a-long-enough-password',
            'password_confirmation' => 'a-long-enough-password',
            'role' => UserRole::Student->value,
        ])->assertSessionHasErrors('guardian_email');

        $this->assertGuest();

        $this->post(route('register'), [
            'name' => 'Amara Osei',
            'email' => 'amara@school.test',
            'password' => 'a-long-enough-password',
            'password_confirmation' => 'a-long-enough-password',
            'role' => UserRole::Student->value,
            'guardian_email' => 'guardian@school.test',
        ])->assertRedirect(route('chat.index'));

        $student = User::query()->where('email', 'amara@school.test')->sole();

        // Sign-up collects no school, year, or class details, so an account is
        // created without them rather than being rejected.
        $this->assertNull($student->grade_level);
        $this->assertNull($student->section);
        $this->assertNull($student->school_name);
        $this->assertSame('guardian@school.test', $student->guardian_email);
        $this->assertSame('', $student->classLabel());
    }

    #[Test]
    public function a_teacher_needs_only_a_name_an_email_and_a_password(): void
    {
        $this->post(route('register'), [
            'name' => 'Priya Raman',
            'email' => 'priya@school.test',
            'password' => 'a-long-enough-password',
            'password_confirmation' => 'a-long-enough-password',
            'role' => UserRole::Teacher->value,
        ])->assertRedirect(route('chat.index'));

        $teacher = User::query()->where('email', 'priya@school.test')->sole();

        $this->assertSame(UserRole::Teacher, $teacher->role);
        $this->assertTrue($teacher->canReviewChats());
        $this->assertNull($teacher->subject);
    }

    #[Test]
    public function profile_details_are_still_accepted_when_a_school_supplies_them(): void
    {
        // The form no longer collects these, but the endpoint still takes them,
        // so a school can bulk-provision accounts with its own import.
        $this->post(route('register'), [
            'name' => 'Amara Osei',
            'email' => 'amara@school.test',
            'password' => 'a-long-enough-password',
            'password_confirmation' => 'a-long-enough-password',
            'role' => UserRole::Student->value,
            'school_name' => 'Riverside High School',
            'grade_level' => '10',
            'section' => 'B',
            'guardian_email' => 'guardian@school.test',
        ])->assertRedirect(route('chat.index'));

        $student = User::query()->where('email', 'amara@school.test')->sole();

        $this->assertSame('10 B', $student->classLabel());
        $this->assertSame('Riverside High School', $student->school_name);
        $this->assertSame('guardian@school.test', $student->guardian_email);
    }

    #[Test]
    public function the_registration_form_does_not_ask_for_school_details(): void
    {
        $html = $this->get(route('register'))->assertOk()->getContent();

        foreach (['school_name', 'grade_level', 'section'] as $field) {
            $this->assertStringNotContainsString(
                'name="'.$field.'"',
                $html,
                "The registration form should not collect {$field}.",
            );
        }

        // But every student must leave a parent or school email, so there is
        // always a trusted adult a worrying report can go to.
        $this->assertStringContainsString('name="guardian_email"', $html);
    }

    #[Test]
    public function the_email_must_be_unique(): void
    {
        User::factory()->students()->create(['email' => 'amara@school.test']);

        $this->post(route('register'), [
            'name' => 'Someone Else',
            'email' => 'amara@school.test',
            'password' => 'a-long-enough-password',
            'password_confirmation' => 'a-long-enough-password',
            'role' => UserRole::Student->value,
        ])->assertSessionHasErrors('email');
    }

    #[Test]
    public function the_password_must_be_confirmed(): void
    {
        $this->post(route('register'), [
            'name' => 'Amara Osei',
            'email' => 'amara@school.test',
            'password' => 'a-long-enough-password',
            'password_confirmation' => 'something-else-entirely',
            'role' => UserRole::Student->value,
        ])->assertSessionHasErrors('password');
    }

    #[Test]
    public function the_role_must_be_a_known_one(): void
    {
        $this->post(route('register'), [
            'name' => 'Mystery',
            'email' => 'mystery@school.test',
            'password' => 'a-long-enough-password',
            'password_confirmation' => 'a-long-enough-password',
            'role' => 'administrator',
        ])->assertSessionHasErrors('role');
    }

    #[Test]
    public function a_guardian_email_must_be_an_email(): void
    {
        $this->post(route('register'), [
            'name' => 'Amara Osei',
            'email' => 'amara@school.test',
            'password' => 'a-long-enough-password',
            'password_confirmation' => 'a-long-enough-password',
            'role' => UserRole::Student->value,
            'grade_level' => '10',
            'section' => 'B',
            'guardian_email' => 'not-an-email',
        ])->assertSessionHasErrors('guardian_email');
    }

    #[Test]
    public function a_guest_cannot_register_while_signed_in(): void
    {
        $this->actingAs(User::factory()->students()->create())
            ->get(route('register'))
            ->assertRedirect();
    }
}
