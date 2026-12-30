<?php

declare(strict_types=1);

namespace App\Modules\Core\Access\Scope;

use App\Models\User;
use App\Modules\Core\Access\Models\UserScope;
use App\Support\Exceptions\ApiException;

/**
 * Immutable location-department scope context for an authenticated request or queued job.
 */
final class ScopeContext
{
    /**
     * @var array<string, true>
     */
    private readonly array $pairLookup;

    /**
     * @param  list<array{location_id: int, department_id: int}>  $allowedPairs
     */
    public function __construct(
        public readonly int $userId,
        public readonly array $allowedPairs,
        public readonly ?int $activeLocationId = null,
        public readonly ?int $activeDepartmentId = null,
    ) {
        $lookup = [];
        foreach ($allowedPairs as $pair) {
            $lookup[$pair['location_id'].':'.$pair['department_id']] = true;
        }
        $this->pairLookup = $lookup;
    }

    /**
     * Build context from a User model, validating optional active selection against user_scopes.
     */
    public static function forUser(User $user, ?int $activeLocationId = null, ?int $activeDepartmentId = null): self
    {
        return self::forUserId((int) $user->id, $activeLocationId, $activeDepartmentId);
    }

    /**
     * Build context for a user ID (also safe for queued jobs after deserializing userId).
     */
    public static function forUserId(int $userId, ?int $activeLocationId = null, ?int $activeDepartmentId = null): self
    {
        if ($userId <= 0) {
            return new self(0, [], null, null);
        }

        $rows = UserScope::query()
            ->where('user_id', $userId)
            ->orderBy('location_id')
            ->orderBy('department_id')
            ->get(['location_id', 'department_id']);

        $pairs = [];
        $lookup = [];
        foreach ($rows as $row) {
            $locationId = (int) $row->location_id;
            $departmentId = (int) $row->department_id;
            $pairs[] = [
                'location_id' => $locationId,
                'department_id' => $departmentId,
            ];
            $lookup[$locationId.':'.$departmentId] = true;
        }

        $resolvedLoc = null;
        $resolvedDept = null;
        if ($activeLocationId !== null && $activeDepartmentId !== null) {
            $key = $activeLocationId.':'.$activeDepartmentId;
            if (isset($lookup[$key])) {
                $resolvedLoc = $activeLocationId;
                $resolvedDept = $activeDepartmentId;
            }
        }

        return new self($userId, $pairs, $resolvedLoc, $resolvedDept);
    }

    /**
     * Reconstruct a live context from serialized payload (e.g., inside a queued job's handle()).
     * Always reloads user_scopes from the database so revoked access takes effect immediately.
     *
     * @param  array{user_id: int, active_location_id?: int|null, active_department_id?: int|null}  $payload
     */
    public static function fromSerialized(array $payload): self
    {
        return self::forUserId(
            (int) $payload['user_id'],
            isset($payload['active_location_id']) ? (int) $payload['active_location_id'] : null,
            isset($payload['active_department_id']) ? (int) $payload['active_department_id'] : null,
        );
    }

    /**
     * Serialize minimal identity fields for passing into queued jobs.
     *
     * @return array{user_id: int, active_location_id: int|null, active_department_id: int|null}
     */
    public function toArray(): array
    {
        return [
            'user_id' => $this->userId,
            'active_location_id' => $this->activeLocationId,
            'active_department_id' => $this->activeDepartmentId,
        ];
    }

    public function hasActivePair(): bool
    {
        return $this->activeLocationId !== null && $this->activeDepartmentId !== null;
    }

    public function contains(int $locationId, int $departmentId): bool
    {
        if ($this->userId <= 0) {
            return false;
        }

        return isset($this->pairLookup[$locationId.':'.$departmentId]);
    }

    public function allowsActive(int $locationId, int $departmentId): bool
    {
        if (! $this->contains($locationId, $departmentId)) {
            return false;
        }

        if (! $this->hasActivePair()) {
            return true;
        }

        return $this->activeLocationId === $locationId
            && $this->activeDepartmentId === $departmentId;
    }

    /**
     * Return a copy narrowed to the specified active pair (must already be in allowedPairs).
     */
    public function withActivePair(?int $locationId, ?int $departmentId): self
    {
        if ($locationId === null || $departmentId === null) {
            return new self($this->userId, $this->allowedPairs, null, null);
        }

        if (! $this->contains($locationId, $departmentId)) {
            return new self($this->userId, $this->allowedPairs, null, null);
        }

        return new self($this->userId, $this->allowedPairs, $locationId, $departmentId);
    }

    /**
     * Guard writes and direct lookups against out-of-scope pairs (404 per docs/05-access-control.md).
     */
    public function assertPairInScope(
        int $locationId,
        int $departmentId,
        string $message = 'Resource not found.',
    ): void {
        if (! $this->contains($locationId, $departmentId)) {
            throw ApiException::notFound($message);
        }
    }
}
