<?php

namespace App\Http\Resources;

use App\Models\DocumentVerification;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProjectResource extends JsonResource
{
    private const PROJECT_DOCUMENT_FIELDS = [
        'methodology_document',
        'verification_certificate',
        'location_map',
        'mrv_report',
    ];

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'title' => $this->name,
            'company_name' => $this->company_name,
            'location' => $this->location,
            'category' => $this->category,
            'standard' => $this->standard,
            'duration_months' => $this->duration_months === null ? null : (int) $this->duration_months,
            'estimated_credits' => (int) ($this->co2_per_year ?? 0),
            'verification_status' => $this->verification_status,
            'price_per_ton' => $this->price_per_ton !== null ? (float) $this->price_per_ton : null,
            'vintage_year' => $this->vintage_year,
            'age_years' => $this->age,
            'area_ha' => $this->area_ha === null ? null : (int) $this->area_ha,
            'families_impacted' => $this->families_impacted === null
                ? null
                : (int) $this->families_impacted,
            'verified_year' => $this->verified_year === null
                ? null
                : (int) $this->verified_year,
            'description' => $this->description,
            'methodology' => $this->methodology,
            'image_url' => $this->imageUrl($request),
            'supporting_documents' => $this->supportingDocuments(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }

    private function imageUrl(Request $request): string
    {
        $imagePath = $this->image
            && file_exists(public_path('images/'.$this->image))
                ? 'images/'.ltrim($this->image, '/')
                : 'images/placeholder-project.jpg';

        return $request->getSchemeAndHttpHost().'/'.$imagePath;
    }

    private function supportingDocuments(): array
    {
        if (! $this->id || ! $this->owner_id) {
            return [];
        }

        return DocumentVerification::query()
            ->where('user_id', $this->owner_id)
            ->whereIn('document_type', $this->projectDocumentTypes())
            ->get()
            ->mapWithKeys(function (DocumentVerification $document) {
                $type = preg_replace("/^project_{$this->id}_/", '', $document->document_type);

                return [
                    $type => [
                        'status' => $document->status,
                        'file_name' => basename($document->document_path),
                        'notes' => $document->notes,
                        'reviewed_at' => $document->reviewed_at?->toISOString(),
                    ],
                ];
            })
            ->all();
    }

    private function projectDocumentTypes(): array
    {
        return collect(self::PROJECT_DOCUMENT_FIELDS)
            ->map(fn (string $field) => "project_{$this->id}_{$field}")
            ->all();
    }
}
