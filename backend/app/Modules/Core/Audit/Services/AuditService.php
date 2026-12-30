<?php

declare(strict_types=1);

namespace App\Modules\Core\Audit\Services;

use App\Models\User;
use App\Modules\Core\Access\Cost\CostFieldRegistry;
use App\Modules\Core\Audit\Models\AuditLog;
use App\Support\Exceptions\ApiException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AuditService
{
    /**
     * Keys stripped permanently before persisting any audit snapshot.
     *
     * @var list<string>
     */
    private const SECRET_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'pan',
        'pan_encrypted',
        'recovery_code',
        'token',
        'secret',
    ];

    /**
     * @var list<string>
     */
    private const ALLOWED_SORTS = ['created_at', 'action', 'entity', 'user_id'];

    /**
     * Append an immutable audit log entry.
     * Safe to invoke inside database transactions (rolls back atomically with parent writes).
     *
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    public function record(
        string $action,
        string $entity,
        int|string|null $entityId = null,
        ?array $old = null,
        ?array $new = null,
        ?User $actor = null,
        ?int $locationId = null,
        ?int $departmentId = null,
        ?Request $request = null,
        bool $diffOnly = true,
    ): AuditLog {
        $resolvedRequest = $request ?? (app()->bound('request') ? app('request') : null);
        $resolvedActor = $actor;

        if ($resolvedActor === null && $resolvedRequest instanceof Request) {
            $requestUser = $resolvedRequest->user();
            if ($requestUser instanceof User) {
                $resolvedActor = $requestUser;
            }
        }

        $cleanOld = $old !== null ? self::stripSecrets($old) : null;
        $cleanNew = $new !== null ? self::stripSecrets($new) : null;

        if ($diffOnly && $cleanOld !== null && $cleanNew !== null) {
            [$cleanOld, $cleanNew] = self::extractChangedDiff($cleanOld, $cleanNew);
        }

        $ip = null;
        $userAgent = null;
        if ($resolvedRequest instanceof Request) {
            $ip = $resolvedRequest->ip();
            $rawAgent = $resolvedRequest->userAgent();
            if (is_string($rawAgent) && $rawAgent !== '') {
                $userAgent = substr($rawAgent, 0, 255);
            }
        }

        return AuditLog::query()->create([
            'user_id' => $resolvedActor?->id,
            'action' => trim($action),
            'entity' => trim($entity),
            'entity_id' => $entityId !== null ? (string) $entityId : null,
            'location_id' => $locationId,
            'department_id' => $departmentId,
            'old' => $cleanOld === [] ? null : $cleanOld,
            'new' => $cleanNew === [] ? null : $cleanNew,
            'ip' => $ip,
            'user_agent' => $userAgent,
            'created_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return LengthAwarePaginator<int, AuditLog>
     */
    public function list(array $params, User $viewer): LengthAwarePaginator
    {
        $query = $this->buildFilteredQuery($params, $viewer);

        $perPage = isset($params['per_page']) ? (int) $params['per_page'] : 25;
        $perPage = max(1, min(200, $perPage));

        return $query->paginate($perPage);
    }

    public function findVisible(AuditLog $auditLog, User $viewer): AuditLog
    {
        $visible = $this->buildBaseVisibleQuery($viewer)
            ->whereKey($auditLog->id)
            ->first();

        if ($visible === null) {
            throw ApiException::notFound('Audit log entry not found.');
        }

        return $visible;
    }

    /**
     * Stream a formula-injection-safe CSV export matching the viewer's scope and cost visibility.
     *
     * @param  array<string, mixed>  $params
     */
    public function streamCsvExport(array $params, User $viewer): StreamedResponse
    {
        $filters = isset($params['filter']) && is_array($params['filter']) ? $params['filter'] : [];

        $this->record(
            action: 'audit.exported',
            entity: 'audit_log',
            new: [
                'search' => isset($params['search']) && is_string($params['search']) ? trim($params['search']) : null,
                'filters' => $filters,
            ],
            actor: $viewer,
        );

        $query = $this->buildFilteredQuery($params, $viewer);
        $filename = 'audit-logs-'.now()->utc()->format('Ymd-His').'.csv';

        return response()->streamDownload(static function () use ($query, $viewer): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'ID',
                'Timestamp (UTC)',
                'Actor',
                'Actor Email',
                'Action',
                'Entity',
                'Entity ID',
                'Location',
                'Department',
                'IP',
                'Old Values',
                'New Values',
            ]);

            $query->chunk(200, static function ($rows) use ($handle, $viewer): void {
                foreach ($rows as $row) {
                    /** @var AuditLog $row */
                    $oldFiltered = $row->old !== null
                        ? CostFieldRegistry::filterPayload($row->old, $viewer, $row->entity)
                        : null;
                    $newFiltered = $row->new !== null
                        ? CostFieldRegistry::filterPayload($row->new, $viewer, $row->entity)
                        : null;

                    $oldJson = $oldFiltered !== null && $oldFiltered !== []
                        ? (string) json_encode($oldFiltered, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                        : '';
                    $newJson = $newFiltered !== null && $newFiltered !== []
                        ? (string) json_encode($newFiltered, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                        : '';

                    fputcsv($handle, [
                        (string) $row->id,
                        self::escapeCsvCell($row->created_at->utc()->format('Y-m-d\TH:i:s\Z')),
                        self::escapeCsvCell($row->user !== null ? $row->user->name : 'System'),
                        self::escapeCsvCell($row->user !== null ? $row->user->email : ''),
                        self::escapeCsvCell($row->action),
                        self::escapeCsvCell($row->entity),
                        self::escapeCsvCell($row->entity_id ?? ''),
                        self::escapeCsvCell($row->location !== null ? $row->location->name : ''),
                        self::escapeCsvCell($row->department !== null ? $row->department->name : ''),
                        self::escapeCsvCell($row->ip ?? ''),
                        self::escapeCsvCell($oldJson),
                        self::escapeCsvCell($newJson),
                    ]);
                }
            });

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /**
     * Neutralize spreadsheet formula injection per docs/11-reports-import-export.md.
     */
    public static function escapeCsvCell(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }

    /**
     * @return Builder<AuditLog>
     */
    private function buildBaseVisibleQuery(User $viewer): Builder
    {
        $userId = (int) $viewer->id;

        return AuditLog::query()
            ->with([
                'user:id,name,email',
                'location:id,code,name',
                'department:id,code,name',
            ])
            ->where(static function (Builder $builder) use ($userId): void {
                $builder->whereNull('audit_logs.location_id')
                    ->orWhereNull('audit_logs.department_id')
                    ->orWhereRaw(
                        'EXISTS (SELECT 1 FROM user_scopes s WHERE s.user_id = ? AND s.location_id = audit_logs.location_id AND s.department_id = audit_logs.department_id)',
                        [$userId],
                    );
            });
    }

    /**
     * @param  array<string, mixed>  $params
     * @return Builder<AuditLog>
     */
    private function buildFilteredQuery(array $params, User $viewer): Builder
    {
        $query = $this->buildBaseVisibleQuery($viewer);

        $search = isset($params['search']) && is_string($params['search']) ? trim($params['search']) : '';
        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $like = '%'.$escaped.'%';
            $query->where(static function (Builder $builder) use ($like): void {
                $builder->where('audit_logs.action', 'like', $like)
                    ->orWhere('audit_logs.entity', 'like', $like)
                    ->orWhere('audit_logs.entity_id', 'like', $like)
                    ->orWhere('audit_logs.ip', 'like', $like)
                    ->orWhereHas('user', static function (Builder $userQuery) use ($like): void {
                        $userQuery->where('name', 'like', $like)
                            ->orWhere('email', 'like', $like);
                    });
            });
        }

        $filters = isset($params['filter']) && is_array($params['filter']) ? $params['filter'] : [];

        if (isset($filters['action']) && is_string($filters['action']) && trim($filters['action']) !== '') {
            $query->where('audit_logs.action', trim($filters['action']));
        }

        if (isset($filters['entity']) && is_string($filters['entity']) && trim($filters['entity']) !== '') {
            $query->where('audit_logs.entity', trim($filters['entity']));
        }

        if (isset($filters['entity_id']) && (is_string($filters['entity_id']) || is_numeric($filters['entity_id']))) {
            $entityId = trim((string) $filters['entity_id']);
            if ($entityId !== '') {
                $query->where('audit_logs.entity_id', $entityId);
            }
        }

        if (isset($filters['user_id']) && is_numeric($filters['user_id'])) {
            $query->where('audit_logs.user_id', (int) $filters['user_id']);
        }

        if (isset($filters['date_from']) && is_string($filters['date_from']) && trim($filters['date_from']) !== '') {
            $from = Carbon::parse(trim($filters['date_from']))->startOfDay();
            $query->where('audit_logs.created_at', '>=', $from);
        }

        if (isset($filters['date_to']) && is_string($filters['date_to']) && trim($filters['date_to']) !== '') {
            $to = Carbon::parse(trim($filters['date_to']))->endOfDay();
            $query->where('audit_logs.created_at', '<=', $to);
        }

        $sortRaw = isset($params['sort']) && is_string($params['sort']) ? trim($params['sort']) : '-created_at';
        $direction = str_starts_with($sortRaw, '-') ? 'desc' : 'asc';
        $column = ltrim($sortRaw, '+-');
        if (! in_array($column, self::ALLOWED_SORTS, true)) {
            $column = 'created_at';
            $direction = 'desc';
        }

        return $query->orderBy('audit_logs.'.$column, $direction)->orderByDesc('audit_logs.id');
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    private static function stripSecrets(array $data): array
    {
        $clean = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array(strtolower(trim($key)), self::SECRET_KEYS, true)) {
                continue;
            }

            if (is_array($value)) {
                $clean[$key] = self::stripSecrets($value);
            } else {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }

    /**
     * Keep only keys whose values differ between $old and $new.
     *
     * @param  array<mixed>  $old
     * @param  array<mixed>  $new
     * @return array{0: array<mixed>, 1: array<mixed>}
     */
    private static function extractChangedDiff(array $old, array $new): array
    {
        $changedOld = [];
        $changedNew = [];

        $keys = array_unique([...array_keys($old), ...array_keys($new)]);
        foreach ($keys as $key) {
            $hasOld = array_key_exists($key, $old);
            $hasNew = array_key_exists($key, $new);
            $oldVal = $hasOld ? $old[$key] : null;
            $newVal = $hasNew ? $new[$key] : null;

            if ($hasOld && $hasNew && $oldVal === $newVal) {
                continue;
            }

            if ($hasOld) {
                $changedOld[$key] = $oldVal;
            }
            if ($hasNew) {
                $changedNew[$key] = $newVal;
            }
        }

        return [$changedOld, $changedNew];
    }
}
