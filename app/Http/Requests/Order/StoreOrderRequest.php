<?php

namespace App\Http\Requests\Order;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user) {
            return false;
        }

        return $user->emissionCalculations()->exists();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        if ($this->has('items') && is_array($this->input('items'))) {
            return [
                'items' => ['required', 'array', 'min:1'],
                'items.*.project_id' => ['required', 'integer', 'exists:projects,id'],
                'items.*.quantity' => ['required', 'integer', 'min:1'],
            ];
        }

        return [
            'proj_id' => ['required', 'integer', 'exists:projects,id'],
            'qty_val' => ['required', 'integer', 'min:1'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('items') && is_array($this->input('items'))) {
            return;
        }

        $this->merge([
            'proj_id' => $this->input('id') ?? $this->input('project_id'),
            'qty_val' => $this->input('qty') ?? $this->input('quantity'),
        ]);
    }

    protected function failedAuthorization(): void
    {
        if (! $this->user()) {
            throw new HttpResponseException(response()->json([
                'success' => false,
                'message' => 'Silakan login terlebih dahulu.',
            ], 401));
        }

        session()->flash(
            'warning',
            'Hitung emisi karbon Anda terlebih dahulu sebelum melakukan pembelian.'
        );

        throw new HttpResponseException(response()->json([
            'success' => false,
            'message' => 'Anda belum memiliki kalkulasi emisi karbon.',
            'redirect_url' => route('calculator'),
        ], 403));
    }
}
