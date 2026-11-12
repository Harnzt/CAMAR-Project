<?php

namespace App\Http\Requests\Admin;

use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProjectRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'company_name' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', Rule::in(Project::CATEGORIES)],
            'location' => ['required', 'string', 'max:255'],
            'standard' => ['nullable', 'string', 'max:255'],
            'duration_months' => ['required', 'integer', 'min:1'],
            'price_per_ton' => ['required', 'numeric', 'min:0'],
            'stock_available' => ['required', 'integer', 'min:0'],
            'area_ha' => ['nullable', 'integer', 'min:0'],
            'co2_per_year' => ['nullable', 'integer', 'min:0'],
            'families_impacted' => ['nullable', 'integer', 'min:0'],
            'verified_year' => ['nullable', 'integer', 'min:1900', 'max:'.now()->year],
            'description' => ['required', 'string', 'max:10000'],
            'methodology' => ['nullable', 'string', 'max:10000'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }
}
