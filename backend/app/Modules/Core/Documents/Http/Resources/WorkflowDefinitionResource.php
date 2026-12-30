<?php

declare(strict_types=1);

namespace App\Modules\Core\Documents\Http\Resources;

use App\Modules\Core\Documents\Models\WorkflowDefinition;
use App\Modules\Core\Documents\Support\WorkflowDocTypeRegistry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin WorkflowDefinition
 */
final class WorkflowDefinitionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'doc_type' => $this->doc_type,
            'doc_type_label' => WorkflowDocTypeRegistry::label($this->doc_type),
            'version' => $this->version,
            'lock_version' => $this->lock_version,
            'status' => $this->status,
            'definition' => $this->definition,
            'required_post_effects' => WorkflowDocTypeRegistry::requiredPostEffects($this->doc_type),
            'published_at' => $this->published_at?->utc()->format('Y-m-d\TH:i:s\Z'),
            'published_by_name' => $this->whenLoaded('publisher', fn (): ?string => $this->publisher?->name),
            'created_at' => $this->created_at?->utc()->format('Y-m-d\TH:i:s\Z'),
            'updated_at' => $this->updated_at?->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }
}
