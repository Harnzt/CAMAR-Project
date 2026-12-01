<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProjectPreferenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isBuyer() ?? false;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        $criterion = ['required', 'integer', 'between:1,5'];

        return [
            'importance.quality' => $criterion,
            'importance.standard' => $criterion,
            'importance.price' => $criterion,
            'importance.location' => $criterion,
            'importance.supply' => $criterion,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'importance.quality.required' => 'Skor prioritas untuk kriteria kualitas wajib diisi.',
            'importance.standard.required' => 'Skor prioritas untuk kriteria standar wajib diisi.',
            'importance.price.required' => 'Skor prioritas untuk kriteria harga wajib diisi.',
            'importance.location.required' => 'Skor prioritas untuk kriteria lokasi wajib diisi.',
            'importance.supply.required' => 'Skor prioritas untuk kriteria supply wajib diisi.',
            'importance.*.integer' => 'Prioritas harus berupa angka bulat 1 sampai 5.',
            'importance.*.between' => 'Prioritas harus berada pada skala 1 (paling rendah) sampai 5 (paling tinggi).',
        ];
    }
}
