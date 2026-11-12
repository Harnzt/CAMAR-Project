<?php

namespace App\Http\Requests\Cart;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class AddToCartRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return ! ($user?->isBuyer() && ! $user->hasEmissionCalculation());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'project_id' => ['required', 'exists:projects,id'],
            'quantity' => ['required', 'integer', 'min:1'],
        ];
    }

    protected function failedAuthorization(): void
    {
        session()->flash(
            'warning',
            'Hitung emisi karbon Anda terlebih dahulu sebelum membeli atau menambahkan proyek ke keranjang.'
        );

        throw new HttpResponseException(response()->json([
            'success' => false,
            'message' => 'Anda belum memiliki kalkulasi emisi karbon.',
            'redirect_url' => route('calculator'),
        ], 403));
    }
}
