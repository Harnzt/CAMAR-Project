<?php

namespace App\Http\Requests\Project;

use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexProjectRequest extends FormRequest
{
    /**
     * Opsi sorting katalog. Default (ketika query kosong) adalah relevance.
     */
    public const SORT_OPTIONS = ['relevance', 'price-low', 'price-high', 'vintage'];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', Rule::in(self::SORT_OPTIONS)],
            'category' => ['nullable', 'string', Rule::in(Project::CATEGORIES)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'sort.in' => 'Opsi urutkan tidak valid.',
            'category.in' => 'Kelompok proyek tidak valid.',
        ];
    }
}
