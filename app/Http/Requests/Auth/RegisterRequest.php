<?php

namespace App\Http\Requests\Auth;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Registration asks only for what a new account genuinely cannot work
     * without: a name, an email, a password, a role — and, for students, a
     * parent or school email, so there is always a trusted adult we can reach.
     *
     * School, year, class details are collected later, if at all. A student
     * who has not told us their year simply has no year recorded, so nothing
     * here may depend on it.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'role' => ['required', Rule::in(array_map(fn (UserRole $role) => $role->value, UserRole::registrable()))],

            // Mandatory for students: without a parent or school address there
            // is no trusted adult to send a worrying report to.
            'guardian_email' => [
                $this->wantsStudent() ? 'required' : 'nullable',
                'string',
                'lowercase',
                'email',
                'max:255',
            ],

            // Still accepted when supplied, so a school that prefers to collect
            // these at sign-up can post them without a code change.
            'school_name' => ['nullable', 'string', 'max:255'],
            'grade_level' => ['nullable', 'string', 'max:50'],
            'section' => ['nullable', 'string', 'max:50'],
            'subject' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'guardian_email.required' => 'A parent or school email is required, so we can always reach a trusted adult.',
            'guardian_email.email' => 'That does not look like a valid email address.',
        ];
    }

    /**
     * The attributes a new account is created from.
     *
     * @return array<string, string|null>
     */
    public function accountAttributes(): array
    {
        $isStudent = $this->wantsStudent();

        return [
            'name' => (string) $this->string('name'),
            'email' => (string) $this->string('email'),
            'password' => (string) $this->string('password'),
            'role' => $this->string('role')->toString(),
            'school_name' => $this->optional('school_name'),
            'grade_level' => $isStudent ? $this->optional('grade_level') : null,
            'section' => $isStudent ? $this->optional('section') : null,
            'subject' => $isStudent ? null : $this->optional('subject'),
            'guardian_email' => $this->optional('guardian_email'),
        ];
    }

    /**
     * An optional field, normalised to null when blank.
     */
    private function optional(string $field): ?string
    {
        return $this->string($field)->toString() ?: null;
    }

    public function wantsStudent(): bool
    {
        return $this->string('role')->toString() === UserRole::Student->value;
    }
}
