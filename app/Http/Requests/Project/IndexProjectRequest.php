<?php

namespace App\Http\Requests\Project;

use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexProjectRequest extends FormRequest
{
    private const SORT_OPTIONS = [
        'relevant',
        'price-low',
        'price-high',
        'newest',
        'capacity',
    ];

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
            'search' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', Rule::in(self::SORT_OPTIONS)],
            'category' => ['nullable', 'string', Rule::in(Project::CATEGORIES)],
        ];
    }
}
