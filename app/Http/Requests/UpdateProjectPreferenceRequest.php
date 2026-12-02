<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Rule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProjectPreferenceRequest extends FormRequest
{
    /**
     * Hanya buyer yang boleh mengubah preferensi.
     */
    public function authorize(): bool
    {
        return $this->user()?->isBuyer() ?? false;
    }

    /**
     * Kriteria SAW biner: 0 (nonaktif) atau 1 (aktif). Kolom lama
     * `importance` (array JSON) tetap dipakai, kini hanya berisi kunci
     * `price` dan `vintage`.
     *
     * @return array<string, array<int, Rule|array|string>>
     */
    public function rules(): array
    {
        return [
            // Checkbox tidak terkirim saat nonaktif, jadi setiap kriteria
            // dikirim berpasangan dengan hidden input bernilai 0.
            'importance' => ['sometimes', 'array'],
            'importance.price' => ['required', 'integer', 'in:0,1'],
            'importance.vintage' => ['required', 'integer', 'in:0,1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'importance.price.integer' => 'Preferensi harga harus berupa nilai 0 atau 1.',
            'importance.vintage.integer' => 'Preferensi tahun vintage harus berupa nilai 0 atau 1.',
        ];
    }
}
