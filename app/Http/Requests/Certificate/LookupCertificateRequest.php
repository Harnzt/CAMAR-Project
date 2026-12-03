<?php

namespace App\Http\Requests\Certificate;

use Illuminate\Foundation\Http\FormRequest;

class LookupCertificateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('nomor')) {
            $this->merge(['nomor' => strtoupper(trim((string) $this->input('nomor')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'nomor' => ['nullable', 'string', 'max:64', 'regex:/^[A-Z0-9-]+$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nomor.max' => 'Nomor sertifikat terlalu panjang.',
            'nomor.regex' => 'Nomor sertifikat hanya berisi huruf, angka, dan tanda hubung, misalnya CAMAR-CERT-20261203-AB12CD.',
        ];
    }
}
