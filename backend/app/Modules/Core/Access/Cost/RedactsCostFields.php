<?php

declare(strict_types=1);

namespace App\Modules\Core\Access\Cost;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * Reusable helper trait for API Resources that need to omit cost/margin keys cleanly.
 */
trait RedactsCostFields
{
    protected function canViewCost(Request $request): bool
    {
        $user = $request->user();

        return CostFieldRegistry::canViewCost($user instanceof User ? $user : null);
    }

    protected function canViewMargin(Request $request): bool
    {
        $user = $request->user();

        return CostFieldRegistry::canViewMargin($user instanceof User ? $user : null);
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    protected function omitCostFields(array $data, Request $request, ?string $entity = null): array
    {
        $user = $request->user();

        return CostFieldRegistry::filterPayload(
            $data,
            $user instanceof User ? $user : null,
            $entity,
        );
    }
}
