<?php

namespace App\Http\Requests\Admin;

use App\Models\AdminActivityLog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FilterAuditLogRequest extends FormRequest
{
    public const ROLE_LABELS = [
        'super_admin' => 'Super Admin',
        'admin' => 'Admin',
        'auditor' => 'Auditor',
    ];

    private const FILTER_KEYS = ['action', 'admin_id', 'role', 'target_type', 'target_id', 'date_from', 'date_to'];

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
            'action' => ['nullable', 'string', 'max:100'],
            'admin_id' => ['nullable', 'integer'],
            'role' => ['nullable', Rule::in(array_keys(self::ROLE_LABELS))],
            'target_type' => ['nullable', Rule::in(array_keys(AdminActivityLog::TARGET_LABELS))],
            'target_id' => ['nullable', 'integer', 'min:1'],
            'date_from' => ['nullable', 'date'],
            'date_to' => array_filter([
                'nullable',
                'date',
                $this->filled('date_from') ? 'after_or_equal:date_from' : null,
            ]),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'date_to.after_or_equal' => 'Tanggal akhir tidak boleh sebelum tanggal awal.',
        ];
    }

    /**
     * Every filter key, with absent values as null and present values as strings.
     *
     * @return array{action: ?string, admin_id: ?string, role: ?string, target_type: ?string, target_id: ?string, date_from: ?string, date_to: ?string}
     */
    public function filters(): array
    {
        return array_map(
            fn ($value) => $value === null ? null : (string) $value,
            array_merge(array_fill_keys(self::FILTER_KEYS, null), $this->validated())
        );
    }
}
