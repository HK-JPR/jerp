<?php

declare(strict_types=1);

namespace App\Modules\Core\Audit\Http\Resources;

use App\Models\User;
use App\Modules\Core\Access\Cost\CostFieldRegistry;
use App\Modules\Core\Audit\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AuditLog
 */
final class AuditLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $viewer = $request->user();
        $resolvedViewer = $viewer instanceof User ? $viewer : null;

        /** @var array<string, mixed>|null $oldFiltered */
        $oldFiltered = $this->old !== null
            ? CostFieldRegistry::filterPayload($this->old, $resolvedViewer, $this->entity)
            : null;
        /** @var array<string, mixed>|null $newFiltered */
        $newFiltered = $this->new !== null
            ? CostFieldRegistry::filterPayload($this->new, $resolvedViewer, $this->entity)
            : null;

        if ($oldFiltered === []) {
            $oldFiltered = null;
        }
        if ($newFiltered === []) {
            $newFiltered = null;
        }

        $changedFields = array_values(array_unique([
            ...($oldFiltered !== null ? array_keys($oldFiltered) : []),
            ...($newFiltered !== null ? array_keys($newFiltered) : []),
        ]));
        sort($changedFields);

        return [
            'id' => $this->id,
            'action' => $this->action,
            'entity' => $this->entity,
            'entity_id' => $this->entity_id,
            'user' => $this->user !== null ? [
                'id' => (int) $this->user->id,
                'name' => (string) $this->user->name,
                'email' => (string) $this->user->email,
            ] : null,
            'location' => $this->location !== null ? [
                'id' => (int) $this->location->id,
                'code' => (string) $this->location->code,
                'name' => (string) $this->location->name,
            ] : null,
            'department' => $this->department !== null ? [
                'id' => (int) $this->department->id,
                'code' => (string) $this->department->code,
                'name' => (string) $this->department->name,
            ] : null,
            'old' => $oldFiltered,
            'new' => $newFiltered,
            'changed_fields' => $changedFields,
            'ip' => $this->ip,
            'user_agent' => $this->user_agent,
            'created_at' => $this->created_at->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }
}
