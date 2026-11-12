<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTransactionStatusRequest extends FormRequest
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
            'status' => [
                'required',
                Rule::in(['pending', 'paid', 'verified', 'completed', 'cancelled', 'refunded', 'failed']),
            ],
            'admin_notes' => ['nullable', 'string', 'max:3000'],
        ];
    }
}
