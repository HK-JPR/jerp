<?php

declare(strict_types=1);

namespace App\Modules\Masters\Services;

use App\Models\User;
use App\Modules\Core\Audit\Services\AuditService;
use App\Modules\Masters\Models\Category;
use App\Modules\Masters\Support\MastersQuerySupport;
use App\Support\Exceptions\ApiException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class CategoryService
{
    private const ALLOWED_SORTS = ['name', 'hsn_code', 'allowed_loss_percent', 'is_active', 'updated_at'];

    public function __construct(
        private readonly AuditService $auditService,
    ) {
    }

    /**
     * @param  array<string, mixed>  $params
     * @return LengthAwarePaginator<int, Category>
     */
    public function list(array $params): LengthAwarePaginator
    {
        $query = Category::query()
            ->with(['parent:id,name', 'metal:id,code,name', 'taxCode:id,code,name,rate'])
            ->withCount(['children', 'items']);

        $search = isset($params['search']) && is_string($params['search']) ? trim($params['search']) : '';
        if ($search !== '') {
            $like = MastersQuerySupport::escapeLike($search);
            $query->where(static function (Builder $builder) use ($like): void {
                $builder->where('name', 'like', $like)->orWhere('hsn_code', 'like', $like);
            });
        }

        $filters = isset($params['filter']) && is_array($params['filter']) ? $params['filter'] : [];
        if (isset($filters['metal_id']) && is_numeric($filters['metal_id'])) {
            $query->where('metal_id', (int) $filters['metal_id']);
        }
        if (array_key_exists('parent_id', $filters) && $filters['parent_id'] !== '') {
            if ($filters['parent_id'] === null || $filters['parent_id'] === 'null') {
                $query->whereNull('parent_id');
            } elseif (is_numeric($filters['parent_id'])) {
                $query->where('parent_id', (int) $filters['parent_id']);
            }
        }
        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== null && $filters['is_active'] !== '') {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        [$col, $dir] = MastersQuerySupport::resolveSort($params, self::ALLOWED_SORTS, 'name');

        return $query->orderBy($col, $dir)->orderBy('id')->paginate(MastersQuerySupport::perPage($params));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Category
    {
        $parentId = isset($data['parent_id']) ? (int) $data['parent_id'] : null;
        $metalId = isset($data['metal_id']) ? (int) $data['metal_id'] : null;
        $taxCodeId = isset($data['tax_code_id']) ? (int) $data['tax_code_id'] : null;
        $name = trim((string) $data['name']);
        $hsnCode = isset($data['hsn_code']) && is_string($data['hsn_code']) && trim($data['hsn_code']) !== ''
            ? trim($data['hsn_code'])
            : null;
        $allowedLoss = MastersQuerySupport::assertDecimalString($data['allowed_loss_percent'] ?? '0.000', 3, 'allowed_loss_percent', '0.000', '100.000');
        $audit = $this->auditService;

        return DB::transaction(static function () use ($parentId, $metalId, $taxCodeId, $name, $hsnCode, $allowedLoss, $actor, $audit): Category {
            $category = Category::query()->create([
                'parent_id' => $parentId,
                'name' => $name,
                'metal_id' => $metalId,
                'hsn_code' => $hsnCode,
                'tax_code_id' => $taxCodeId,
                'allowed_loss_percent' => $allowedLoss,
                'is_active' => true,
                'version' => 1,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $audit->record(
                action: 'master.category.created',
                entity: 'category',
                entityId: $category->id,
                new: ['name' => $name, 'parent_id' => $parentId, 'hsn_code' => $hsnCode, 'allowed_loss_percent' => $allowedLoss],
                actor: $actor,
            );

            return $category->load(['parent:id,name', 'metal:id,code,name', 'taxCode:id,code,name,rate'])->loadCount(['children', 'items']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Category $category, array $data, User $actor): Category
    {
        $expectedVersion = (int) $data['version'];
        $parentId = isset($data['parent_id']) ? (int) $data['parent_id'] : null;
        $metalId = isset($data['metal_id']) ? (int) $data['metal_id'] : null;
        $taxCodeId = isset($data['tax_code_id']) ? (int) $data['tax_code_id'] : null;
        $name = trim((string) $data['name']);
        $hsnCode = isset($data['hsn_code']) && is_string($data['hsn_code']) && trim($data['hsn_code']) !== ''
            ? trim($data['hsn_code'])
            : null;
        $allowedLoss = MastersQuerySupport::assertDecimalString($data['allowed_loss_percent'] ?? '0.000', 3, 'allowed_loss_percent', '0.000', '100.000');

        $this->assertNoCycle($category->id, $parentId);
        $audit = $this->auditService;

        return DB::transaction(static function () use ($category, $expectedVersion, $parentId, $metalId, $taxCodeId, $name, $hsnCode, $allowedLoss, $actor, $audit): Category {
            $locked = Category::query()->whereKey($category->id)->lockForUpdate()->firstOrFail();
            MastersQuerySupport::assertVersion($locked, $expectedVersion, 'Category');

            $old = [
                'parent_id' => $locked->parent_id,
                'name' => $locked->name,
                'metal_id' => $locked->metal_id,
                'hsn_code' => $locked->hsn_code,
                'tax_code_id' => $locked->tax_code_id,
                'allowed_loss_percent' => $locked->allowed_loss_percent,
            ];

            $locked->forceFill([
                'parent_id' => $parentId,
                'name' => $name,
                'metal_id' => $metalId,
                'hsn_code' => $hsnCode,
                'tax_code_id' => $taxCodeId,
                'allowed_loss_percent' => $allowedLoss,
                'version' => $locked->version + 1,
                'updated_by' => $actor->id,
            ])->save();

            $audit->record(
                action: 'master.category.updated',
                entity: 'category',
                entityId: $locked->id,
                old: $old,
                new: [
                    'parent_id' => $locked->parent_id,
                    'name' => $locked->name,
                    'metal_id' => $locked->metal_id,
                    'hsn_code' => $locked->hsn_code,
                    'tax_code_id' => $locked->tax_code_id,
                    'allowed_loss_percent' => $locked->allowed_loss_percent,
                ],
                actor: $actor,
            );

            return $locked->load(['parent:id,name', 'metal:id,code,name', 'taxCode:id,code,name,rate'])->loadCount(['children', 'items']);
        });
    }

    public function setActive(Category $category, bool $active, int $expectedVersion, User $actor): Category
    {
        $audit = $this->auditService;

        return DB::transaction(static function () use ($category, $active, $expectedVersion, $actor, $audit): Category {
            $locked = Category::query()->whereKey($category->id)->lockForUpdate()->firstOrFail();
            MastersQuerySupport::assertVersion($locked, $expectedVersion, 'Category');

            if (! $active && $locked->children()->where('is_active', true)->exists()) {
                throw ApiException::conflict(
                    'Deactivate all active sub-categories first.',
                    'CATEGORY_HAS_ACTIVE_CHILDREN',
                );
            }

            $oldActive = $locked->is_active;
            $locked->forceFill([
                'is_active' => $active,
                'version' => $locked->version + 1,
                'updated_by' => $actor->id,
            ])->save();

            $audit->record(
                action: $active ? 'master.category.activated' : 'master.category.deactivated',
                entity: 'category',
                entityId: $locked->id,
                old: ['is_active' => $oldActive],
                new: ['is_active' => $active],
                actor: $actor,
            );

            return $locked->load(['parent:id,name', 'metal:id,code,name', 'taxCode:id,code,name,rate'])->loadCount(['children', 'items']);
        });
    }

    private function assertNoCycle(int $categoryId, ?int $proposedParentId): void
    {
        $cursor = $proposedParentId;
        $visited = [$categoryId => true];

        while ($cursor !== null) {
            if (isset($visited[$cursor])) {
                throw ApiException::unprocessable(
                    'A category cannot be its own parent or descendant.',
                    'CATEGORY_CYCLE',
                    ['parent_id' => ['Selected parent category would create a circular hierarchy.']],
                );
            }
            $visited[$cursor] = true;
            $next = Category::query()->whereKey($cursor)->value('parent_id');
            $cursor = $next !== null ? (int) $next : null;
        }
    }
}
