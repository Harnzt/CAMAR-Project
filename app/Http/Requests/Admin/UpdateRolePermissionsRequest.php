<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateRolePermissionsRequest extends FormRequest
{
    /**
     * Uses Gate::authorize so RolePolicy can answer 404 for non-administrator roles.
     */
    public function authorize(): bool
    {
        Gate::forUser($this->user())->authorize('update', $this->route('role'));

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['integer', 'exists:permissions,id'],
        ];
    }
}
