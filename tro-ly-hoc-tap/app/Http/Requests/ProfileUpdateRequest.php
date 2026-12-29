<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        // MSSV định danh sinh viên trong danh sách lớp nên chỉ tự khai được một lần, sau đó quản trị viên mới sửa được
        $canSetCode = $this->user()->isStudent() && ! $this->user()->student_code;

        return ($canSetCode ? [
            'student_code' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique(User::class, 'student_code')],
        ] : []) + [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($this->user()->id),
            ],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('student_code')) {
            $code = trim((string) $this->input('student_code'));
            $this->merge(['student_code' => $code !== '' ? strtoupper($code) : null]);
        }
    }
}
