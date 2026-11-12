<?php

namespace App\Http\Requests\Calculator;

use Illuminate\Foundation\Http\FormRequest;

class StoreCalculationRequest extends FormRequest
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
            'mode' => ['nullable', 'in:personal,company'],
            'total_kg' => ['required', 'numeric', 'min:0.0001'],
            'details' => ['required', 'array'],
            'details.*' => ['nullable', 'numeric', 'min:0'],
            'scope_details' => ['nullable', 'array'],
            'scope_details.scope1' => ['nullable', 'array'],
            'scope_details.scope2' => ['nullable', 'array'],
            'scope_details.scope3' => ['nullable', 'array'],
            'scope_details.scope1.*.source' => ['required_with:scope_details.scope1.*', 'string', 'max:150'],
            'scope_details.scope1.*.activity' => ['required_with:scope_details.scope1.*', 'string', 'max:255'],
            'scope_details.scope1.*.quantity' => ['required_with:scope_details.scope1.*', 'numeric', 'min:0'],
            'scope_details.scope1.*.unit' => ['required_with:scope_details.scope1.*', 'string', 'max:80'],
            'scope_details.scope1.*.emission_factor' => ['required_with:scope_details.scope1.*', 'numeric', 'min:0'],
            'scope_details.scope1.*.value_kg' => ['required_with:scope_details.scope1.*', 'numeric', 'min:0'],
            'scope_details.scope2.*.source' => ['required_with:scope_details.scope2.*', 'string', 'max:150'],
            'scope_details.scope2.*.activity' => ['required_with:scope_details.scope2.*', 'string', 'max:255'],
            'scope_details.scope2.*.quantity' => ['required_with:scope_details.scope2.*', 'numeric', 'min:0'],
            'scope_details.scope2.*.unit' => ['required_with:scope_details.scope2.*', 'string', 'max:80'],
            'scope_details.scope2.*.emission_factor' => ['required_with:scope_details.scope2.*', 'numeric', 'min:0'],
            'scope_details.scope2.*.value_kg' => ['required_with:scope_details.scope2.*', 'numeric', 'min:0'],
            'scope_details.scope3.*.source' => ['required_with:scope_details.scope3.*', 'string', 'max:150'],
            'scope_details.scope3.*.activity' => ['required_with:scope_details.scope3.*', 'string', 'max:255'],
            'scope_details.scope3.*.quantity' => ['required_with:scope_details.scope3.*', 'numeric', 'min:0'],
            'scope_details.scope3.*.unit' => ['required_with:scope_details.scope3.*', 'string', 'max:80'],
            'scope_details.scope3.*.emission_factor' => ['required_with:scope_details.scope3.*', 'numeric', 'min:0'],
            'scope_details.scope3.*.value_kg' => ['required_with:scope_details.scope3.*', 'numeric', 'min:0'],
            'scope_details.*.*.input_type' => ['nullable', 'string', 'max:100'],
            'scope_details.*.*.transport_mode' => ['nullable', 'string', 'max:80'],
            'scope_details.*.*.transport_class' => ['nullable', 'string', 'max:80'],
            'scope_details.*.*.distance_km' => ['nullable', 'numeric', 'min:0'],
            'scope_details.*.*.origin' => ['nullable', 'string', 'max:150'],
            'scope_details.*.*.origin_name' => ['nullable', 'string', 'max:255'],
            'scope_details.*.*.destination' => ['nullable', 'string', 'max:150'],
            'scope_details.*.*.destination_name' => ['nullable', 'string', 'max:255'],
            'scope_details.*.*.passengers' => ['nullable', 'numeric', 'min:0'],
            'scope_details.*.*.cabin_class' => ['nullable', 'string', 'max:80'],
        ];
    }
}
