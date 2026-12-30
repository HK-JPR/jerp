<?php

declare(strict_types=1);

namespace App\Modules\Core\Access\Cost;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Base API Resource that automatically omits restricted cost and margin keys from responses
 * using CostFieldRegistry (keys are omitted entirely, never nulled or zeroed).
 */
abstract class CostAwareResource extends JsonResource
{
    use RedactsCostFields;

    /**
     * @return array<string, mixed>
     */
    final public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $filtered */
        $filtered = $this->omitCostFields(
            $this->resourceAttributes($request),
            $request,
            $this->costEntity(),
        );

        return $filtered;
    }

    /**
     * Optional entity key from CostFieldRegistry::allEntities() (e.g., 'tag', 'purchase_document').
     */
    protected function costEntity(): ?string
    {
        return null;
    }

    /**
     * @return array<string, mixed>
     */
    abstract protected function resourceAttributes(Request $request): array;
}
