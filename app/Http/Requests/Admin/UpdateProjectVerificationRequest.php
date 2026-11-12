<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProjectVerificationRequest extends FormRequest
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
        return [
            'verification_status' => [
                'required',
                Rule::in(['pending', 'approved', 'rejected', 'revision_required']),
            ],
            'notes' => ['nullable', 'string', 'max:3000'],
        ];
    }
}
