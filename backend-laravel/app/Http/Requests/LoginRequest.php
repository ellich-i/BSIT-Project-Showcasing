<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:72'],
            'account_type' => ['required', Rule::in(['student', 'teacher', 'admin'])],
            'year_level' => ['nullable'],
            'section' => ['nullable', 'string'],
        ];
    }
}
