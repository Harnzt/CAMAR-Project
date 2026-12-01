<?php

namespace App\Http\Requests\Auth;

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
            'password' => ['required', 'min:8'],
            'confirm_password' => ['required', 'same:password'],
            'address' => ['required', 'string', 'max:500'],
            'phone' => ['required', 'string', 'max:20'],
            'country' => ['required', 'string', 'max:100'],
            'province' => ['required', 'string', 'max:100'],
            'regency' => ['required', 'string', 'max:100'],
            'district' => ['required', 'string', 'max:100'],
            'postal_code' => ['required', 'digits:5'],
            'email' => ['required', 'email', 'unique:users,email'],
        ];

        if ($this->input('account_category') === 'company') {
            return array_merge($rules, [
                'company_name' => ['required', 'string', 'max:255'],
                'full_name' => ['required', 'string', 'max:50'],
                'position' => ['required', 'string', 'max:50'],
                'industry' => ['required', 'string', 'max:50'],
                'akta' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
                'npwp' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
                'nib' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
                'iso' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            ]);
        }

        return array_merge($rules, [
            'name' => ['required', 'string', 'max:50'],
            'npwp' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'job_title' => ['required', 'string', 'max:50'],
        ]);
    }
}
