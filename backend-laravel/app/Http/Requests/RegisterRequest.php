<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** Tidy the input before the rules run. */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => strtolower(trim((string) $this->input('email'))),
            // Empty student ID becomes null so the unique index is not hit by ''
            'student_id' => strtoupper(trim((string) $this->input('student_id'))) ?: null,
            'teacher_code' => strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $this->input('teacher_code'))),
        ]);
    }

    public function rules(): array
    {
        $isStudent = $this->input('account_type') === 'student';
        $year = (int) $this->input('year_level');

        return [
            'full_name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            // bcrypt only uses the first 72 bytes, so we refuse longer passwords.
            'password' => ['required', 'string', 'min:8', 'max:72'],
            'account_type' => ['required', Rule::in(['student', 'teacher'])],

            'student_id' => [Rule::requiredIf($isStudent), 'nullable', 'regex:/^[A-Z0-9-]{1,30}$/', 'unique:users,student_id'],
            'year_level' => [Rule::requiredIf($isStudent), 'nullable', 'integer', 'between:1,4'],
            'section' => [Rule::requiredIf($isStudent), 'nullable', 'regex:/^BSIT '.$year.'-[1-9]$/'],

            'teacher_code' => [Rule::requiredIf(! $isStudent), 'nullable', 'size:8'],
        ];
    }

    public function messages(): array
    {
        return [
            'student_id.regex' => 'Enter a valid Student ID.',
            'student_id.unique' => 'Student ID is already registered.',
            'email.unique' => 'Email is already registered.',
            'section.regex' => 'Choose a valid year level and section (example: BSIT 3-1).',
            'password.max' => 'Password must be 72 characters or fewer.',
        ];
    }

    /** The front end shows only "message", so make it the first problem. */
    protected function failedValidation(Validator $validator): void
    {
        throw new \Illuminate\Validation\ValidationException($validator);
    }
}
