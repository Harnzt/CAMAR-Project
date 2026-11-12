<?php

namespace App\Http\Requests\Order;

use Illuminate\Foundation\Http\FormRequest;

class ConfirmOrderRequest extends FormRequest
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
            'payment_method' => ['required', 'in:transfer,ewallet,qris,midtrans'],
            'transaction_ids' => ['nullable', 'array'],
            'transaction_ids.*' => ['integer'],
        ];
    }
}
