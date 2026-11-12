<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'role' => ['required', 'in:buyer'],
            'account_category' => ['required', 'in:company,personal'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'confirm_password' => ['required', 'same:password'],
            'phone' => ['required', 'string', 'max:30'],
            'address' => ['required', 'string', 'max:500'],
            'name' => ['nullable', 'string', 'max:100'],
            'job_title' => ['nullable', 'string', 'max:100'],
            'company_name' => ['nullable', 'string', 'max:255'],
            'full_name' => ['nullable', 'string', 'max:100'],
            'position' => ['nullable', 'string', 'max:100'],
            'industry' => ['nullable', 'string', 'max:100'],
            'documents' => ['nullable', 'array'],
            'documents.npwp' => ['nullable', 'string', 'max:255'],
            'documents.akta' => ['nullable', 'string', 'max:255'],
            'documents.nib' => ['nullable', 'string', 'max:255'],
            'documents.iso' => ['nullable', 'string', 'max:255'],
        ];

        if ($this->input('account_category') === 'personal') {
            $rules = array_merge($rules, [
                'name' => ['required', 'string', 'max:100'],
                'job_title' => ['required', 'string', 'max:100'],
                'documents.npwp' => ['required', 'string', 'max:255'],
            ]);
        }

        if ($this->input('account_category') === 'company') {
            $rules = array_merge($rules, [
                'company_name' => ['required', 'string', 'max:255'],
                'full_name' => ['required', 'string', 'max:100'],
                'position' => ['required', 'string', 'max:100'],
                'industry' => ['required', 'string', 'max:100'],
                'documents.npwp' => ['required', 'string', 'max:255'],
                'documents.akta' => ['required', 'string', 'max:255'],
                'documents.nib' => ['required', 'string', 'max:255'],
            ]);
        }

        return $rules;
    }
}
