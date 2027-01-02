<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Models\User;
use App\Modules\Core\Access\Scope\ScopeContextHolder;
use App\Modules\Core\Audit\Services\AuditService;
use App\Modules\Core\Organization\Models\Department;
use App\Modules\Core\Organization\Models\Location;
use App\Modules\Core\Settings\Services\SettingService;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Tag;
use App\Modules\Inventory\Models\TagStone;
use App\Modules\Masters\Models\Item;
use App\Modules\Masters\Models\Party;
use App\Modules\Masters\Models\Purity;
use App\Modules\Masters\Models\Stone;
use App\Support\Decimal\DecimalMath;
use App\Support\Decimal\Money;
use App\Support\Decimal\PurityValue;
use App\Support\Decimal\Weight;
use App\Support\Exceptions\ApiException;
use DateTimeInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Sole service permitted to mutate tags, tag_stones, stock_movements, and stock_balances
 * (AGENTS.md rule 2, docs/08-stock-accounting.md).
 *
 * Every mutation executes in a database transaction with deterministic row locks and
 * exact bcmath arithmetic. Movements are strictly append-only; cancel via reversal.
 */
final class StockService
{
    public const TIMEZONE = 'Asia/Kolkata';

    private const HUID_PATTERN = '/^[A-Z0-9]{6}$/';

    public function __construct(
        private readonly AuditService $auditService,
        private readonly SettingService $settingService,
        private readonly ScopeContextHolder $scopeContextHolder,
    ) {
    }

    /**
     * Create a new serialized tag in `in_stock` status with optional stones,
     * append its inbound stock movement, and update stock_balances atomically.
     *
     * @param  array<string, mixed>  $data
     */
    public function createTag(
        array $data,
        string $docType,
        int $docId,
        ?User $actor = null,
        DateTimeInterface|string|null $occurredAt = null,
    ): Tag {
        $tagNo = trim((string) ($data['tag_no'] ?? ''));
        if ($tagNo === '') {
            throw ApiException::unprocessable('Tag number is required.', 'VALIDATION_ERROR', [
                'tag_no' => ['Tag number is required.'],
            ]);
        }

        $itemId = (int) $data['item_id'];
        $purityId = (int) $data['purity_id'];
        $locationId = (int) $data['location_id'];
        $departmentId = (int) $data['department_id'];
        $pcs = isset($data['pcs']) ? max(1, (int) $data['pcs']) : 1;

        $huid = $this->normalizeHuid(isset($data['huid']) && is_string($data['huid']) ? $data['huid'] : null);

        $grossWt = Weight::of(DecimalMath::assertDecimalString($data['gross_wt'] ?? null, 'gross_wt', 3, '0.000'));
        $stoneWt = Weight::of(DecimalMath::assertDecimalString($data['stone_wt'] ?? '0.000', 'stone_wt', 3, '0.000'));
        $netWt = $grossWt->sub($stoneWt);
        if ($netWt->isNegative()) {
            throw ApiException::unprocessable(
                'Tag net weight cannot be negative.',
                'INVALID_WEIGHT',
                ['net_wt' => ['Net weight must be greater than or equal to 0.000 g.']],
            );
        }

        $costMetal = Money::of(DecimalMath::assertDecimalString($data['cost_metal'] ?? '0.00', 'cost_metal', 2, '0.00'));
        $costMaking = Money::of(DecimalMath::assertDecimalString($data['cost_making'] ?? '0.00', 'cost_making', 2, '0.00'));
        $costStone = Money::of(DecimalMath::assertDecimalString($data['cost_stone'] ?? '0.00', 'cost_stone', 2, '0.00'));
        $costOther = Money::of(DecimalMath::assertDecimalString($data['cost_other'] ?? '0.00', 'cost_other', 2, '0.00'));

        /** @var list<array<string, mixed>> $stones */
        $stones = isset($data['stones']) && is_array($data['stones']) ? array_values($data['stones']) : [];
        $occurred = $this->normalizeTimestamp($occurredAt);

        return DB::transaction(function () use (
            $data,
            $tagNo,
            $itemId,
            $purityId,
            $locationId,
            $departmentId,
            $pcs,
            $huid,
            $grossWt,
            $stoneWt,
            $netWt,
            $costMetal,
            $costMaking,
            $costStone,
            $costOther,
            $stones,
            $docType,
            $docId,
            $actor,
            $occurred,
        ): Tag {
            $item = Item::query()->whereKey($itemId)->firstOrFail();
            $purity = Purity::query()->whereKey($purityId)->firstOrFail();
            Location::query()->whereKey($locationId)->firstOrFail();
            Department::query()->whereKey($departmentId)->firstOrFail();

            if (! $item->is_active || ! $purity->is_active) {
                throw ApiException::unprocessable('Item and purity must be active to create a tag.', 'VALIDATION_ERROR');
            }

            if (Tag::query()->withoutAreaScope()->where('tag_no', $tagNo)->exists()) {
                throw ApiException::unprocessable(
                    "Tag number '{$tagNo}' already exists.",
                    'DUPLICATE_TAG_NO',
                    ['tag_no' => ["Tag number '{$tagNo}' is already in use."]],
                );
            }

            if ($huid !== null) {
                $this->assertActiveHuidAvailable($huid);
            }

            $purityValue = PurityValue::of($purity->percent, 'purity_percent');
            $fineWt = $netWt->fineFor($purityValue);

            try {
                $tag = Tag::query()->create([
                    'tag_no' => $tagNo,
                    'item_id' => $itemId,
                    'design_id' => isset($data['design_id']) ? (int) $data['design_id'] : null,
                    'purity_id' => $purityId,
                    'huid' => $huid,
                    'gross_wt' => $grossWt->value(),
                    'stone_wt' => $stoneWt->value(),
                    'net_wt' => $netWt->value(),
                    'fine_wt' => $fineWt->value(),
                    'pcs' => $pcs,
                    'size' => isset($data['size']) && is_string($data['size']) ? trim($data['size']) : null,
                    'status' => Tag::STATUS_IN_STOCK,
                    'reserved_document_id' => null,
                    'location_id' => $locationId,
                    'department_id' => $departmentId,
                    'holder_party_id' => null,
                    'cost_metal' => $costMetal->value(),
                    'cost_making' => $costMaking->value(),
                    'cost_stone' => $costStone->value(),
                    'cost_other' => $costOther->value(),
                    'cost_code' => isset($data['cost_code']) && is_string($data['cost_code']) ? trim($data['cost_code']) : null,
                    'image' => isset($data['image']) && is_string($data['image']) ? trim($data['image']) : null,
                    'version' => 1,
                    'created_by' => $actor?->id,
                    'updated_by' => $actor?->id,
                ]);
            } catch (QueryException $e) {
                $this->rethrowUniqueViolation($e, $tagNo, $huid);
                throw $e;
            }

            foreach ($stones as $stoneData) {
                $stoneId = (int) $stoneData['stone_id'];
                Stone::query()->whereKey($stoneId)->firstOrFail();

                $carat = DecimalMath::assertDecimalString($stoneData['carat'] ?? '0.000', 'carat', 3, '0.000');
                $rate = DecimalMath::assertDecimalString($stoneData['rate'] ?? '0.00', 'rate', 2, '0.00');
                $amount = isset($stoneData['amount']) && is_string($stoneData['amount'])
                    ? DecimalMath::assertDecimalString($stoneData['amount'], 'amount', 2, '0.00')
                    : DecimalMath::mul($carat, $rate, Money::SCALE);

                TagStone::query()->create([
                    'tag_id' => $tag->id,
                    'stone_id' => $stoneId,
                    'pcs' => isset($stoneData['pcs']) ? max(1, (int) $stoneData['pcs']) : 1,
                    'carat' => DecimalMath::roundHalfUp($carat, 3),
                    'rate' => DecimalMath::roundHalfUp($rate, 2),
                    'amount' => DecimalMath::roundHalfUp($amount, 2),
                    'certificate_no' => isset($stoneData['certificate_no']) && is_string($stoneData['certificate_no'])
                        ? trim($stoneData['certificate_no'])
                        : null,
                    'created_by' => $actor?->id,
                    'updated_by' => $actor?->id,
                ]);
            }

            $this->recordMovementAndUpdateBalances(
                docType: $docType,
                docId: $docId,
                tagId: $tag->id,
                itemId: $itemId,
                purityId: $purityId,
                fromLocationId: null,
                fromDepartmentId: null,
                fromHolderId: null,
                toLocationId: $locationId,
                toDepartmentId: $departmentId,
                toHolderId: null,
                pcs: $pcs,
                grossWt: $grossWt,
                netWt: $netWt,
                fineWt: $fineWt,
                occurredAt: $occurred,
                actor: $actor,
            );

            $this->auditService->record(
                action: 'stock.tag.created',
                entity: 'tag',
                entityId: $tag->id,
                new: [
                    'tag_no' => $tag->tag_no,
                    'status' => $tag->status,
                    'huid' => $tag->huid,
                    'gross_wt' => $tag->gross_wt,
                    'net_wt' => $tag->net_wt,
                    'fine_wt' => $tag->fine_wt,
                    'location_id' => $locationId,
                    'department_id' => $departmentId,
                ],
                actor: $actor,
                locationId: $locationId,
                departmentId: $departmentId,
            );

            return $tag->load('stones');
        });
    }

    /**
     * Reserve an `in_stock` tag for a specific document (status-only transition).
     */
    public function reserveTag(int $tagId, int $documentId, ?User $actor = null): Tag
    {
        return DB::transaction(function () use ($tagId, $documentId, $actor): Tag {
            $tag = $this->lockTag($tagId);
            $this->assertStatusIn($tag, [Tag::STATUS_IN_STOCK], 'Only in_stock tags can be reserved.');

            $tag->forceFill([
                'status' => Tag::STATUS_RESERVED,
                'reserved_document_id' => $documentId,
                'version' => $tag->version + 1,
                'updated_by' => $actor?->id,
            ])->save();

            $this->auditService->record(
                action: 'stock.tag.reserved',
                entity: 'tag',
                entityId: $tag->id,
                old: ['status' => Tag::STATUS_IN_STOCK, 'reserved_document_id' => null],
                new: ['status' => Tag::STATUS_RESERVED, 'reserved_document_id' => $documentId],
                actor: $actor,
                locationId: $tag->location_id,
                departmentId: $tag->department_id,
            );

            return $tag;
        });
    }

    /**
     * Release a tag reserved for the specified document back to `in_stock`.
     */
    public function releaseTag(int $tagId, int $documentId, ?User $actor = null): Tag
    {
        return DB::transaction(function () use ($tagId, $documentId, $actor): Tag {
            $tag = $this->lockTag($tagId);
            if ($tag->status !== Tag::STATUS_RESERVED || $tag->reserved_document_id !== $documentId) {
                throw ApiException::conflict(
                    'Tag can only be released by the document that reserved it.',
                    'INVALID_TAG_STATUS',
                );
            }

            $tag->forceFill([
                'status' => Tag::STATUS_IN_STOCK,
                'reserved_document_id' => null,
                'version' => $tag->version + 1,
                'updated_by' => $actor?->id,
            ])->save();

            $this->auditService->record(
                action: 'stock.tag.released',
                entity: 'tag',
                entityId: $tag->id,
                old: ['status' => Tag::STATUS_RESERVED, 'reserved_document_id' => $documentId],
                new: ['status' => Tag::STATUS_IN_STOCK, 'reserved_document_id' => null],
                actor: $actor,
                locationId: $tag->location_id,
                departmentId: $tag->department_id,
            );

            return $tag;
        });
    }

    /**
     * Sell a tag. Strictly allowed only from `in_stock` or `reserved` for the exact same `$docId`
     * (docs/08-stock-accounting.md). Enforces `huid.required` setting per location (docs/13-compliance-india.md).
     */
    public function sellTag(
        int $tagId,
        string $docType,
        int $docId,
        ?User $actor = null,
        DateTimeInterface|string|null $occurredAt = null,
    ): StockMovement {
        $occurred = $this->normalizeTimestamp($occurredAt);
        $asOfDate = $occurred->copy()->timezone(self::TIMEZONE)->format('Y-m-d');

        return DB::transaction(function () use ($tagId, $docType, $docId, $actor, $occurred, $asOfDate): StockMovement {
            $tag = $this->lockTag($tagId);
            $tag->loadMissing(['item', 'purity.metal']);

            $isEligible = $tag->status === Tag::STATUS_IN_STOCK
                || ($tag->status === Tag::STATUS_RESERVED && $tag->reserved_document_id === $docId);

            if (! $isEligible) {
                throw ApiException::conflict(
                    "Tag '{$tag->tag_no}' in status '{$tag->status}' cannot be sold for this document.",
                    'INVALID_TAG_STATUS',
                );
            }

            $this->assertHuidCompliantForSale($tag, $asOfDate);

            $oldStatus = $tag->status;
            $tag->forceFill([
                'status' => Tag::STATUS_SOLD,
                'reserved_document_id' => null,
                'version' => $tag->version + 1,
                'updated_by' => $actor?->id,
            ])->save();

            $movement = $this->recordMovementAndUpdateBalances(
                docType: $docType,
                docId: $docId,
                tagId: $tag->id,
                itemId: $tag->item_id,
                purityId: $tag->purity_id,
                fromLocationId: $tag->location_id,
                fromDepartmentId: $tag->department_id,
                fromHolderId: $tag->holder_party_id,
                toLocationId: null,
                toDepartmentId: null,
                toHolderId: null,
                pcs: $tag->pcs,
                grossWt: Weight::of($tag->gross_wt),
                netWt: Weight::of($tag->net_wt),
                fineWt: Weight::of($tag->fine_wt),
                occurredAt: $occurred,
                actor: $actor,
            );

            $this->auditService->record(
                action: 'stock.tag.sold',
                entity: 'tag',
                entityId: $tag->id,
                old: ['status' => $oldStatus],
                new: ['status' => Tag::STATUS_SOLD, 'doc_type' => $docType, 'doc_id' => $docId],
                actor: $actor,
                locationId: $tag->location_id,
                departmentId: $tag->department_id,
            );

            return $movement;
        });
    }

    /**
     * Return a sold tag back into `in_stock` at the given location and department.
     */
    public function returnSoldTag(
        int $tagId,
        string $docType,
        int $docId,
        int $toLocationId,
        int $toDepartmentId,
        ?User $actor = null,
        DateTimeInterface|string|null $occurredAt = null,
    ): StockMovement {
        $occurred = $this->normalizeTimestamp($occurredAt);

        return DB::transaction(function () use ($tagId, $docType, $docId, $toLocationId, $toDepartmentId, $actor, $occurred): StockMovement {
            $tag = $this->lockTag($tagId);
            $this->assertStatusIn($tag, [Tag::STATUS_SOLD], 'Only sold tags can be returned via sales return.');
            Location::query()->whereKey($toLocationId)->firstOrFail();
            Department::query()->whereKey($toDepartmentId)->firstOrFail();

            if ($tag->huid !== null) {
                $this->assertActiveHuidAvailable($tag->huid, $tag->id);
            }

            $tag->forceFill([
                'status' => Tag::STATUS_IN_STOCK,
                'location_id' => $toLocationId,
                'department_id' => $toDepartmentId,
                'holder_party_id' => null,
                'reserved_document_id' => null,
                'version' => $tag->version + 1,
                'updated_by' => $actor?->id,
            ])->save();

            return $this->recordMovementAndUpdateBalances(
                docType: $docType,
                docId: $docId,
                tagId: $tag->id,
                itemId: $tag->item_id,
                purityId: $tag->purity_id,
                fromLocationId: null,
                fromDepartmentId: null,
                fromHolderId: null,
                toLocationId: $toLocationId,
                toDepartmentId: $toDepartmentId,
                toHolderId: null,
                pcs: $tag->pcs,
                grossWt: Weight::of($tag->gross_wt),
                netWt: Weight::of($tag->net_wt),
                fineWt: Weight::of($tag->fine_wt),
                occurredAt: $occurred,
                actor: $actor,
            );
        });
    }

    /**
     * Atomically transfer an `in_stock` tag to another location/department.
     */
    public function moveTag(
        int $tagId,
        string $docType,
        int $docId,
        int $toLocationId,
        int $toDepartmentId,
        ?User $actor = null,
        DateTimeInterface|string|null $occurredAt = null,
    ): StockMovement {
        $occurred = $this->normalizeTimestamp($occurredAt);

        return DB::transaction(function () use ($tagId, $docType, $docId, $toLocationId, $toDepartmentId, $actor, $occurred): StockMovement {
            $tag = $this->lockTag($tagId);
            $this->assertStatusIn($tag, [Tag::STATUS_IN_STOCK], 'Only in_stock tags can be moved.');
            Location::query()->whereKey($toLocationId)->firstOrFail();
            Department::query()->whereKey($toDepartmentId)->firstOrFail();

            $fromLocationId = $tag->location_id;
            $fromDepartmentId = $tag->department_id;
            $fromHolderId = $tag->holder_party_id;

            $tag->forceFill([
                'location_id' => $toLocationId,
                'department_id' => $toDepartmentId,
                'holder_party_id' => null,
                'version' => $tag->version + 1,
                'updated_by' => $actor?->id,
            ])->save();

            return $this->recordMovementAndUpdateBalances(
                docType: $docType,
                docId: $docId,
                tagId: $tag->id,
                itemId: $tag->item_id,
                purityId: $tag->purity_id,
                fromLocationId: $fromLocationId,
                fromDepartmentId: $fromDepartmentId,
                fromHolderId: $fromHolderId,
                toLocationId: $toLocationId,
                toDepartmentId: $toDepartmentId,
                toHolderId: null,
                pcs: $tag->pcs,
                grossWt: Weight::of($tag->gross_wt),
                netWt: Weight::of($tag->net_wt),
                fineWt: Weight::of($tag->fine_wt),
                occurredAt: $occurred,
                actor: $actor,
            );
        });
    }

    /**
     * Mark an `in_stock` tag as `in_transit`. Balance stays at source until `receiveTag()`.
     */
    public function dispatchTag(int $tagId, ?User $actor = null): Tag
    {
        return DB::transaction(function () use ($tagId, $actor): Tag {
            $tag = $this->lockTag($tagId);
            $this->assertStatusIn($tag, [Tag::STATUS_IN_STOCK], 'Only in_stock tags can be dispatched.');

            $tag->forceFill([
                'status' => Tag::STATUS_IN_TRANSIT,
                'version' => $tag->version + 1,
                'updated_by' => $actor?->id,
            ])->save();

            $this->auditService->record(
                action: 'stock.tag.dispatched',
                entity: 'tag',
                entityId: $tag->id,
                old: ['status' => Tag::STATUS_IN_STOCK],
                new: ['status' => Tag::STATUS_IN_TRANSIT],
                actor: $actor,
                locationId: $tag->location_id,
                departmentId: $tag->department_id,
            );

            return $tag;
        });
    }

    /**
     * Receive an `in_transit` tag at the destination location/department and record the movement.
     */
    public function receiveTag(
        int $tagId,
        string $docType,
        int $docId,
        int $toLocationId,
        int $toDepartmentId,
        ?User $actor = null,
        DateTimeInterface|string|null $occurredAt = null,
    ): StockMovement {
        $occurred = $this->normalizeTimestamp($occurredAt);

        return DB::transaction(function () use ($tagId, $docType, $docId, $toLocationId, $toDepartmentId, $actor, $occurred): StockMovement {
            $tag = $this->lockTag($tagId);
            $this->assertStatusIn($tag, [Tag::STATUS_IN_TRANSIT], 'Only in_transit tags can be received.');
            Location::query()->whereKey($toLocationId)->firstOrFail();
            Department::query()->whereKey($toDepartmentId)->firstOrFail();

            $fromLocationId = $tag->location_id;
            $fromDepartmentId = $tag->department_id;
            $fromHolderId = $tag->holder_party_id;

            $tag->forceFill([
                'status' => Tag::STATUS_IN_STOCK,
                'location_id' => $toLocationId,
                'department_id' => $toDepartmentId,
                'holder_party_id' => null,
                'version' => $tag->version + 1,
                'updated_by' => $actor?->id,
            ])->save();

            return $this->recordMovementAndUpdateBalances(
                docType: $docType,
                docId: $docId,
                tagId: $tag->id,
                itemId: $tag->item_id,
                purityId: $tag->purity_id,
                fromLocationId: $fromLocationId,
                fromDepartmentId: $fromDepartmentId,
                fromHolderId: $fromHolderId,
                toLocationId: $toLocationId,
                toDepartmentId: $toDepartmentId,
                toHolderId: null,
                pcs: $tag->pcs,
                grossWt: Weight::of($tag->gross_wt),
                netWt: Weight::of($tag->net_wt),
                fineWt: Weight::of($tag->fine_wt),
                occurredAt: $occurred,
                actor: $actor,
            );
        });
    }

    /**
     * Issue an `in_stock` tag to a party (`on_approval` or `with_karigar`).
     */
    public function issueTagToParty(
        int $tagId,
        int $partyId,
        string $targetStatus,
        string $docType,
        int $docId,
        ?User $actor = null,
        DateTimeInterface|string|null $occurredAt = null,
    ): StockMovement {
        if (! in_array($targetStatus, [Tag::STATUS_ON_APPROVAL, Tag::STATUS_WITH_KARIGAR], true)) {
            throw ApiException::unprocessable(
                'Target status must be on_approval or with_karigar.',
                'INVALID_TAG_STATUS',
            );
        }

        $occurred = $this->normalizeTimestamp($occurredAt);

        return DB::transaction(function () use ($tagId, $partyId, $targetStatus, $docType, $docId, $actor, $occurred): StockMovement {
            $tag = $this->lockTag($tagId);
            $this->assertStatusIn($tag, [Tag::STATUS_IN_STOCK], 'Only in_stock tags can be issued to a party.');
            Party::query()->whereKey($partyId)->firstOrFail();

            $tag->forceFill([
                'status' => $targetStatus,
                'holder_party_id' => $partyId,
                'version' => $tag->version + 1,
                'updated_by' => $actor?->id,
            ])->save();

            return $this->recordMovementAndUpdateBalances(
                docType: $docType,
                docId: $docId,
                tagId: $tag->id,
                itemId: $tag->item_id,
                purityId: $tag->purity_id,
                fromLocationId: $tag->location_id,
                fromDepartmentId: $tag->department_id,
                fromHolderId: null,
                toLocationId: $tag->location_id,
                toDepartmentId: $tag->department_id,
                toHolderId: $partyId,
                pcs: $tag->pcs,
                grossWt: Weight::of($tag->gross_wt),
                netWt: Weight::of($tag->net_wt),
                fineWt: Weight::of($tag->fine_wt),
                occurredAt: $occurred,
                actor: $actor,
            );
        });
    }

    /**
     * Return a tag from `on_approval` or `with_karigar` custody back to `in_stock`.
     */
    public function returnTagFromParty(
        int $tagId,
        string $docType,
        int $docId,
        ?int $toLocationId = null,
        ?int $toDepartmentId = null,
        ?User $actor = null,
        DateTimeInterface|string|null $occurredAt = null,
    ): StockMovement {
        $occurred = $this->normalizeTimestamp($occurredAt);

        return DB::transaction(function () use ($tagId, $docType, $docId, $toLocationId, $toDepartmentId, $actor, $occurred): StockMovement {
            $tag = $this->lockTag($tagId);
            $this->assertStatusIn(
                $tag,
                [Tag::STATUS_ON_APPROVAL, Tag::STATUS_WITH_KARIGAR],
                'Only on_approval or with_karigar tags can be returned from custody.',
            );

            $fromLocationId = $tag->location_id;
            $fromDepartmentId = $tag->department_id;
            $fromHolderId = $tag->holder_party_id;

            $destLocationId = $toLocationId ?? $fromLocationId;
            $destDepartmentId = $toDepartmentId ?? $fromDepartmentId;
            Location::query()->whereKey($destLocationId)->firstOrFail();
            Department::query()->whereKey($destDepartmentId)->firstOrFail();

            $tag->forceFill([
                'status' => Tag::STATUS_IN_STOCK,
                'location_id' => $destLocationId,
                'department_id' => $destDepartmentId,
                'holder_party_id' => null,
                'version' => $tag->version + 1,
                'updated_by' => $actor?->id,
            ])->save();

            return $this->recordMovementAndUpdateBalances(
                docType: $docType,
                docId: $docId,
                tagId: $tag->id,
                itemId: $tag->item_id,
                purityId: $tag->purity_id,
                fromLocationId: $fromLocationId,
                fromDepartmentId: $fromDepartmentId,
                fromHolderId: $fromHolderId,
                toLocationId: $destLocationId,
                toDepartmentId: $destDepartmentId,
                toHolderId: null,
                pcs: $tag->pcs,
                grossWt: Weight::of($tag->gross_wt),
                netWt: Weight::of($tag->net_wt),
                fineWt: Weight::of($tag->fine_wt),
                occurredAt: $occurred,
                actor: $actor,
            );
        });
    }

    /**
     * Mark an `in_stock` tag as `returned_to_supplier` with an outbound movement.
     */
    public function returnTagToSupplier(
        int $tagId,
        string $docType,
        int $docId,
        ?User $actor = null,
        DateTimeInterface|string|null $occurredAt = null,
    ): StockMovement {
        return $this->writeOffTag($tagId, Tag::STATUS_RETURNED_TO_SUPPLIER, $docType, $docId, $actor, $occurredAt);
    }

    /**
     * Mark an `in_stock` tag as `melted` with an outbound movement.
     */
    public function meltTag(
        int $tagId,
        string $docType,
        int $docId,
        ?User $actor = null,
        DateTimeInterface|string|null $occurredAt = null,
    ): StockMovement {
        return $this->writeOffTag($tagId, Tag::STATUS_MELTED, $docType, $docId, $actor, $occurredAt);
    }

    /**
     * Receive loose stock into a location/department (optional holder party).
     *
     * @param  array<string, mixed>  $data
     */
    public function receiveLoose(
        array $data,
        string $docType,
        int $docId,
        ?User $actor = null,
        DateTimeInterface|string|null $occurredAt = null,
    ): StockMovement {
        [$itemId, $purityId, $pcs, $grossWt, $netWt, $fineWt] = $this->validateLoosePayload($data);
        $locationId = (int) $data['location_id'];
        $departmentId = (int) $data['department_id'];
        $holderId = isset($data['holder_party_id']) ? (int) $data['holder_party_id'] : null;
        $occurred = $this->normalizeTimestamp($occurredAt);

        return DB::transaction(function () use (
            $itemId,
            $purityId,
            $locationId,
            $departmentId,
            $holderId,
            $pcs,
            $grossWt,
            $netWt,
            $fineWt,
            $docType,
            $docId,
            $actor,
            $occurred,
        ): StockMovement {
            return $this->recordMovementAndUpdateBalances(
                docType: $docType,
                docId: $docId,
                tagId: null,
                itemId: $itemId,
                purityId: $purityId,
                fromLocationId: null,
                fromDepartmentId: null,
                fromHolderId: null,
                toLocationId: $locationId,
                toDepartmentId: $departmentId,
                toHolderId: $holderId,
                pcs: $pcs,
                grossWt: $grossWt,
                netWt: $netWt,
                fineWt: $fineWt,
                occurredAt: $occurred,
                actor: $actor,
            );
        });
    }

    /**
     * Issue loose stock out of a location/department. Fails with 422 INSUFFICIENT_STOCK on negative balance.
     *
     * @param  array<string, mixed>  $data
     */
    public function issueLoose(
        array $data,
        string $docType,
        int $docId,
        ?User $actor = null,
        DateTimeInterface|string|null $occurredAt = null,
    ): StockMovement {
        [$itemId, $purityId, $pcs, $grossWt, $netWt, $fineWt] = $this->validateLoosePayload($data);
        $locationId = (int) $data['location_id'];
        $departmentId = (int) $data['department_id'];
        $holderId = isset($data['holder_party_id']) ? (int) $data['holder_party_id'] : null;
        $occurred = $this->normalizeTimestamp($occurredAt);

        return DB::transaction(function () use (
            $itemId,
            $purityId,
            $locationId,
            $departmentId,
            $holderId,
            $pcs,
            $grossWt,
            $netWt,
            $fineWt,
            $docType,
            $docId,
            $actor,
            $occurred,
        ): StockMovement {
            return $this->recordMovementAndUpdateBalances(
                docType: $docType,
                docId: $docId,
                tagId: null,
                itemId: $itemId,
                purityId: $purityId,
                fromLocationId: $locationId,
                fromDepartmentId: $departmentId,
                fromHolderId: $holderId,
                toLocationId: null,
                toDepartmentId: null,
                toHolderId: null,
                pcs: $pcs,
                grossWt: $grossWt,
                netWt: $netWt,
                fineWt: $fineWt,
                occurredAt: $occurred,
                actor: $actor,
            );
        });
    }

    /**
     * Move loose stock internally between location/department/holder buckets.
     *
     * @param  array<string, mixed>  $data
     */
    public function moveLoose(
        array $data,
        string $docType,
        int $docId,
        ?User $actor = null,
        DateTimeInterface|string|null $occurredAt = null,
    ): StockMovement {
        [$itemId, $purityId, $pcs, $grossWt, $netWt, $fineWt] = $this->validateLoosePayload($data);
        $fromLocationId = (int) $data['from_location_id'];
        $fromDepartmentId = (int) $data['from_department_id'];
        $fromHolderId = isset($data['from_holder_id']) ? (int) $data['from_holder_id'] : null;
        $toLocationId = (int) $data['to_location_id'];
        $toDepartmentId = (int) $data['to_department_id'];
        $toHolderId = isset($data['to_holder_id']) ? (int) $data['to_holder_id'] : null;
        $occurred = $this->normalizeTimestamp($occurredAt);

        return DB::transaction(function () use (
            $itemId,
            $purityId,
            $fromLocationId,
            $fromDepartmentId,
            $fromHolderId,
            $toLocationId,
            $toDepartmentId,
            $toHolderId,
            $pcs,
            $grossWt,
            $netWt,
            $fineWt,
            $docType,
            $docId,
            $actor,
            $occurred,
        ): StockMovement {
            return $this->recordMovementAndUpdateBalances(
                docType: $docType,
                docId: $docId,
                tagId: null,
                itemId: $itemId,
                purityId: $purityId,
                fromLocationId: $fromLocationId,
                fromDepartmentId: $fromDepartmentId,
                fromHolderId: $fromHolderId,
                toLocationId: $toLocationId,
                toDepartmentId: $toDepartmentId,
                toHolderId: $toHolderId,
                pcs: $pcs,
                grossWt: $grossWt,
                netWt: $netWt,
                fineWt: $fineWt,
                occurredAt: $occurred,
                actor: $actor,
            );
        });
    }

    /**
     * Reverse a single immutable stock movement by appending an inverse movement with `reversal_of_id`.
     */
    public function reverseMovement(
        int $movementId,
        string $docType,
        int $docId,
        ?User $actor = null,
        ?string $reason = null,
        DateTimeInterface|string|null $occurredAt = null,
    ): StockMovement {
        $occurred = $this->normalizeTimestamp($occurredAt);

        return DB::transaction(function () use ($movementId, $docType, $docId, $actor, $reason, $occurred): StockMovement {
            $original = StockMovement::query()->whereKey($movementId)->lockForUpdate()->firstOrFail();

            if ($original->reversal_of_id !== null) {
                throw ApiException::unprocessable(
                    'A reversal movement cannot itself be reversed.',
                    'CANNOT_REVERSE_REVERSAL',
                );
            }

            if (StockMovement::query()->where('reversal_of_id', $original->id)->exists()) {
                throw ApiException::conflict(
                    'This stock movement has already been reversed.',
                    'MOVEMENT_ALREADY_REVERSED',
                );
            }

            // Swap from <-> to
            $revFromLoc = $original->to_location_id;
            $revFromDept = $original->to_department_id;
            $revFromHolder = $original->to_holder_id;
            $revToLoc = $original->from_location_id;
            $revToDept = $original->from_department_id;
            $revToHolder = $original->from_holder_id;

            $movement = $this->recordMovementAndUpdateBalances(
                docType: $docType,
                docId: $docId,
                tagId: $original->tag_id,
                itemId: $original->item_id,
                purityId: $original->purity_id,
                fromLocationId: $revFromLoc,
                fromDepartmentId: $revFromDept,
                fromHolderId: $revFromHolder,
                toLocationId: $revToLoc,
                toDepartmentId: $revToDept,
                toHolderId: $revToHolder,
                pcs: $original->pcs,
                grossWt: Weight::of($original->gross_wt),
                netWt: Weight::of($original->net_wt),
                fineWt: Weight::of($original->fine_wt),
                occurredAt: $occurred,
                actor: $actor,
                reversalOfId: $original->id,
            );

            if ($original->tag_id !== null) {
                $this->restoreTagAfterReversal($original, $actor);
            }

            $this->auditService->record(
                action: 'stock.movement.reversed',
                entity: 'stock_movement',
                entityId: $original->id,
                new: [
                    'reversal_movement_id' => $movement->id,
                    'doc_type' => $docType,
                    'doc_id' => $docId,
                    'reason' => $reason,
                ],
                actor: $actor,
                locationId: $revToLoc ?? $revFromLoc,
                departmentId: $revToDept ?? $revFromDept,
            );

            return $movement;
        });
    }

    /**
     * Reverse every unreversed movement belonging to a document in reverse chronological order.
     *
     * @return list<StockMovement>
     */
    public function reverseDocument(
        string $originalDocType,
        int $originalDocId,
        string $reversalDocType,
        int $reversalDocId,
        ?User $actor = null,
        ?string $reason = null,
    ): array {
        return DB::transaction(function () use ($originalDocType, $originalDocId, $reversalDocType, $reversalDocId, $actor, $reason): array {
            $originals = StockMovement::query()
                ->where('doc_type', $originalDocType)
                ->where('doc_id', $originalDocId)
                ->whereNull('reversal_of_id')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->get();

            $reversals = [];
            foreach ($originals as $original) {
                if (StockMovement::query()->where('reversal_of_id', $original->id)->exists()) {
                    continue;
                }

                $reversals[] = $this->reverseMovement(
                    movementId: $original->id,
                    docType: $reversalDocType,
                    docId: $reversalDocId,
                    actor: $actor,
                    reason: $reason,
                );
            }

            return $reversals;
        });
    }

    /**
     * Replay all stock_movements with exact bcmath and compare against stock_balances.
     * Returns an empty array when every bucket matches identically.
     *
     * @return list<array<string, mixed>>
     */
    public function reconcileBalances(): array
    {
        return $this->scopeContextHolder->bypass('stock.reconcile_balances', function (): array {
            $expected = $this->computeBalancesFromMovements();
            $actual = [];

            $rows = StockBalance::query()->withoutAreaScope()->get();
            foreach ($rows as $row) {
                $key = $this->bucketKey($row->item_id, $row->purity_id, $row->location_id, $row->department_id, $row->holder_party_id);
                $actual[$key] = [
                    'item_id' => $row->item_id,
                    'purity_id' => $row->purity_id,
                    'location_id' => $row->location_id,
                    'department_id' => $row->department_id,
                    'holder_party_id' => $row->holder_party_id,
                    'pcs' => $row->pcs,
                    'gross_wt' => DecimalMath::normalize($row->gross_wt, 3),
                    'net_wt' => DecimalMath::normalize($row->net_wt, 3),
                    'fine_wt' => DecimalMath::normalize($row->fine_wt, 3),
                ];
            }

            $allKeys = array_values(array_unique([...array_keys($expected), ...array_keys($actual)]));
            sort($allKeys);

            $discrepancies = [];
            foreach ($allKeys as $key) {
                $exp = $expected[$key] ?? null;
                $act = $actual[$key] ?? null;

                if ($exp !== null && $act === null) {
                    $discrepancies[] = ['type' => 'missing_in_balance', 'bucket' => $key, 'expected' => $exp, 'actual' => null];

                    continue;
                }

                if ($exp === null && $act !== null) {
                    $discrepancies[] = ['type' => 'extra_in_balance', 'bucket' => $key, 'expected' => null, 'actual' => $act];

                    continue;
                }

                $matches = $exp['pcs'] === $act['pcs']
                    && DecimalMath::cmp($exp['gross_wt'], $act['gross_wt'], 3) === 0
                    && DecimalMath::cmp($exp['net_wt'], $act['net_wt'], 3) === 0
                    && DecimalMath::cmp($exp['fine_wt'], $act['fine_wt'], 3) === 0;

                if (! $matches) {
                    $discrepancies[] = ['type' => 'mismatch', 'bucket' => $key, 'expected' => $exp, 'actual' => $act];
                }
            }

            return $discrepancies;
        });
    }

    /**
     * Rebuild stock_balances completely from stock_movements inside one transaction.
     *
     * @return array{buckets: int}
     */
    public function rebuildBalances(): array
    {
        return $this->scopeContextHolder->bypass('stock.rebuild_balances', function (): array {
            return DB::transaction(function (): array {
                $computed = $this->computeBalancesFromMovements();
                StockBalance::query()->withoutAreaScope()->delete();

                $now = Carbon::now('UTC');
                foreach ($computed as $bucket) {
                    StockBalance::query()->withoutAreaScope()->create([
                        'item_id' => $bucket['item_id'],
                        'purity_id' => $bucket['purity_id'],
                        'location_id' => $bucket['location_id'],
                        'department_id' => $bucket['department_id'],
                        'holder_party_id' => $bucket['holder_party_id'],
                        'pcs' => $bucket['pcs'],
                        'gross_wt' => $bucket['gross_wt'],
                        'net_wt' => $bucket['net_wt'],
                        'fine_wt' => $bucket['fine_wt'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }

                return ['buckets' => count($computed)];
            });
        });
    }

    private function writeOffTag(
        int $tagId,
        string $targetStatus,
        string $docType,
        int $docId,
        ?User $actor,
        DateTimeInterface|string|null $occurredAt,
    ): StockMovement {
        $occurred = $this->normalizeTimestamp($occurredAt);

        return DB::transaction(function () use ($tagId, $targetStatus, $docType, $docId, $actor, $occurred): StockMovement {
            $tag = $this->lockTag($tagId);
            $this->assertStatusIn($tag, [Tag::STATUS_IN_STOCK], "Only in_stock tags can move to '{$targetStatus}'.");

            $tag->forceFill([
                'status' => $targetStatus,
                'reserved_document_id' => null,
                'version' => $tag->version + 1,
                'updated_by' => $actor?->id,
            ])->save();

            return $this->recordMovementAndUpdateBalances(
                docType: $docType,
                docId: $docId,
                tagId: $tag->id,
                itemId: $tag->item_id,
                purityId: $tag->purity_id,
                fromLocationId: $tag->location_id,
                fromDepartmentId: $tag->department_id,
                fromHolderId: $tag->holder_party_id,
                toLocationId: null,
                toDepartmentId: null,
                toHolderId: null,
                pcs: $tag->pcs,
                grossWt: Weight::of($tag->gross_wt),
                netWt: Weight::of($tag->net_wt),
                fineWt: Weight::of($tag->fine_wt),
                occurredAt: $occurred,
                actor: $actor,
            );
        });
    }

    private function restoreTagAfterReversal(StockMovement $original, ?User $actor): void
    {
        $tag = $this->lockTag((int) $original->tag_id);

        if ($original->from_location_id === null || $original->from_department_id === null) {
            // Reversing an inbound movement (e.g., cancelled purchase/opening/return).
            $tag->forceFill([
                'status' => Tag::STATUS_RETURNED_TO_SUPPLIER,
                'holder_party_id' => null,
                'reserved_document_id' => null,
                'version' => $tag->version + 1,
                'updated_by' => $actor?->id,
            ])->save();

            return;
        }

        // Reversing an outbound or internal movement restores tag to its `from_*` bucket.
        $restoredStatus = $original->from_holder_id !== null
            ? Tag::STATUS_WITH_KARIGAR
            : Tag::STATUS_IN_STOCK;

        if ($tag->huid !== null) {
            $this->assertActiveHuidAvailable($tag->huid, $tag->id);
        }

        $tag->forceFill([
            'status' => $restoredStatus,
            'location_id' => $original->from_location_id,
            'department_id' => $original->from_department_id,
            'holder_party_id' => $original->from_holder_id,
            'reserved_document_id' => null,
            'version' => $tag->version + 1,
            'updated_by' => $actor?->id,
        ])->save();
    }

    private function recordMovementAndUpdateBalances(
        string $docType,
        int $docId,
        ?int $tagId,
        int $itemId,
        int $purityId,
        ?int $fromLocationId,
        ?int $fromDepartmentId,
        ?int $fromHolderId,
        ?int $toLocationId,
        ?int $toDepartmentId,
        ?int $toHolderId,
        int $pcs,
        Weight $grossWt,
        Weight $netWt,
        Weight $fineWt,
        Carbon $occurredAt,
        ?User $actor,
        ?int $reversalOfId = null,
    ): StockMovement {
        $deltas = [];
        if ($fromLocationId !== null && $fromDepartmentId !== null) {
            $key = $this->bucketKey($itemId, $purityId, $fromLocationId, $fromDepartmentId, $fromHolderId);
            $deltas[$key] = [
                'item_id' => $itemId,
                'purity_id' => $purityId,
                'location_id' => $fromLocationId,
                'department_id' => $fromDepartmentId,
                'holder_party_id' => $fromHolderId,
                'sign' => -1,
            ];
        }

        if ($toLocationId !== null && $toDepartmentId !== null) {
            $key = $this->bucketKey($itemId, $purityId, $toLocationId, $toDepartmentId, $toHolderId);
            if (isset($deltas[$key])) {
                // Moving a bucket onto itself is a no-op on balance.
                unset($deltas[$key]);
            } else {
                $deltas[$key] = [
                    'item_id' => $itemId,
                    'purity_id' => $purityId,
                    'location_id' => $toLocationId,
                    'department_id' => $toDepartmentId,
                    'holder_party_id' => $toHolderId,
                    'sign' => 1,
                ];
            }
        }

        // Lock balance buckets in deterministic key order to avoid deadlocks.
        ksort($deltas);
        foreach ($deltas as $delta) {
            $this->applyBalanceDelta(
                itemId: $delta['item_id'],
                purityId: $delta['purity_id'],
                locationId: $delta['location_id'],
                departmentId: $delta['department_id'],
                holderPartyId: $delta['holder_party_id'],
                pcsDelta: $delta['sign'] * $pcs,
                grossWt: $grossWt,
                netWt: $netWt,
                fineWt: $fineWt,
                isOutbound: $delta['sign'] < 0,
            );
        }

        try {
            return StockMovement::query()->create([
                'occurred_at' => $occurredAt,
                'doc_type' => $docType,
                'doc_id' => $docId,
                'tag_id' => $tagId,
                'item_id' => $itemId,
                'purity_id' => $purityId,
                'from_location_id' => $fromLocationId,
                'from_department_id' => $fromDepartmentId,
                'from_holder_id' => $fromHolderId,
                'to_location_id' => $toLocationId,
                'to_department_id' => $toDepartmentId,
                'to_holder_id' => $toHolderId,
                'pcs' => $pcs,
                'gross_wt' => $grossWt->value(),
                'net_wt' => $netWt->value(),
                'fine_wt' => $fineWt->value(),
                'reversal_of_id' => $reversalOfId,
                'created_by' => $actor?->id,
                'created_at' => Carbon::now('UTC'),
            ]);
        } catch (QueryException $e) {
            if ($reversalOfId !== null && str_contains($e->getMessage(), 'stock_movements_reversal_of_unique')) {
                throw ApiException::conflict(
                    'This stock movement has already been reversed.',
                    'MOVEMENT_ALREADY_REVERSED',
                );
            }
            throw $e;
        }
    }

    private function applyBalanceDelta(
        int $itemId,
        int $purityId,
        int $locationId,
        int $departmentId,
        ?int $holderPartyId,
        int $pcsDelta,
        Weight $grossWt,
        Weight $netWt,
        Weight $fineWt,
        bool $isOutbound,
    ): void {
        $holderKey = $holderPartyId ?? 0;

        $balance = $this->scopeContextHolder->bypass('stock.lock_balance_bucket', static function () use (
            $itemId,
            $purityId,
            $locationId,
            $departmentId,
            $holderKey,
            $holderPartyId,
            $isOutbound,
        ): ?StockBalance {
            $existing = StockBalance::query()
                ->withoutAreaScope()
                ->where('item_id', $itemId)
                ->where('purity_id', $purityId)
                ->where('location_id', $locationId)
                ->where('department_id', $departmentId)
                ->where('holder_party_key', $holderKey)
                ->lockForUpdate()
                ->first();

            if ($existing !== null || $isOutbound) {
                return $existing;
            }

            return StockBalance::query()->withoutAreaScope()->create([
                'item_id' => $itemId,
                'purity_id' => $purityId,
                'location_id' => $locationId,
                'department_id' => $departmentId,
                'holder_party_id' => $holderPartyId,
                'pcs' => 0,
                'gross_wt' => '0.000',
                'net_wt' => '0.000',
                'fine_wt' => '0.000',
            ]);
        });

        if ($balance === null) {
            throw ApiException::unprocessable(
                'Insufficient stock available in this location/department bucket.',
                'INSUFFICIENT_STOCK',
            );
        }

        $newPcs = $balance->pcs + $pcsDelta;
        $curGross = Weight::of($balance->gross_wt);
        $curNet = Weight::of($balance->net_wt);
        $curFine = Weight::of($balance->fine_wt);

        $newGross = $isOutbound ? $curGross->sub($grossWt) : $curGross->add($grossWt);
        $newNet = $isOutbound ? $curNet->sub($netWt) : $curNet->add($netWt);
        $newFine = $isOutbound ? $curFine->sub($fineWt) : $curFine->add($fineWt);

        if ($newPcs < 0 || $newGross->isNegative() || $newNet->isNegative() || $newFine->isNegative()) {
            throw ApiException::unprocessable(
                'Insufficient stock available; movement would make balance negative.',
                'INSUFFICIENT_STOCK',
            );
        }

        $balance->forceFill([
            'pcs' => $newPcs,
            'gross_wt' => $newGross->value(),
            'net_wt' => $newNet->value(),
            'fine_wt' => $newFine->value(),
        ])->save();
    }

    /**
     * @return array<string, array{item_id: int, purity_id: int, location_id: int, department_id: int, holder_party_id: int|null, pcs: int, gross_wt: string, net_wt: string, fine_wt: string}>
     */
    private function computeBalancesFromMovements(): array
    {
        $buckets = [];

        StockMovement::query()
            ->orderBy('id')
            ->chunkById(500, function ($movements) use (&$buckets): void {
                foreach ($movements as $m) {
                    if ($m->from_location_id !== null && $m->from_department_id !== null) {
                        $key = $this->bucketKey($m->item_id, $m->purity_id, $m->from_location_id, $m->from_department_id, $m->from_holder_id);
                        $buckets[$key] ??= [
                            'item_id' => $m->item_id,
                            'purity_id' => $m->purity_id,
                            'location_id' => $m->from_location_id,
                            'department_id' => $m->from_department_id,
                            'holder_party_id' => $m->from_holder_id,
                            'pcs' => 0,
                            'gross_wt' => '0.000',
                            'net_wt' => '0.000',
                            'fine_wt' => '0.000',
                        ];
                        $buckets[$key]['pcs'] -= $m->pcs;
                        $buckets[$key]['gross_wt'] = DecimalMath::sub($buckets[$key]['gross_wt'], $m->gross_wt, 3);
                        $buckets[$key]['net_wt'] = DecimalMath::sub($buckets[$key]['net_wt'], $m->net_wt, 3);
                        $buckets[$key]['fine_wt'] = DecimalMath::sub($buckets[$key]['fine_wt'], $m->fine_wt, 3);
                    }

                    if ($m->to_location_id !== null && $m->to_department_id !== null) {
                        $key = $this->bucketKey($m->item_id, $m->purity_id, $m->to_location_id, $m->to_department_id, $m->to_holder_id);
                        $buckets[$key] ??= [
                            'item_id' => $m->item_id,
                            'purity_id' => $m->purity_id,
                            'location_id' => $m->to_location_id,
                            'department_id' => $m->to_department_id,
                            'holder_party_id' => $m->to_holder_id,
                            'pcs' => 0,
                            'gross_wt' => '0.000',
                            'net_wt' => '0.000',
                            'fine_wt' => '0.000',
                        ];
                        $buckets[$key]['pcs'] += $m->pcs;
                        $buckets[$key]['gross_wt'] = DecimalMath::add($buckets[$key]['gross_wt'], $m->gross_wt, 3);
                        $buckets[$key]['net_wt'] = DecimalMath::add($buckets[$key]['net_wt'], $m->net_wt, 3);
                        $buckets[$key]['fine_wt'] = DecimalMath::add($buckets[$key]['fine_wt'], $m->fine_wt, 3);
                    }
                }
            });

        return $buckets;
    }

    private function lockTag(int $tagId): Tag
    {
        return $this->scopeContextHolder->bypass('stock.lock_tag', static function () use ($tagId): Tag {
            return Tag::query()->withoutAreaScope()->whereKey($tagId)->lockForUpdate()->firstOrFail();
        });
    }

    /**
     * @param  list<string>  $allowedStatuses
     */
    private function assertStatusIn(Tag $tag, array $allowedStatuses, string $message): void
    {
        if (! in_array($tag->status, $allowedStatuses, true)) {
            throw ApiException::conflict($message, 'INVALID_TAG_STATUS');
        }
    }

    private function assertHuidCompliantForSale(Tag $tag, string $asOfDate): void
    {
        $huidRequired = $this->settingService->getValue('huid.required', $asOfDate, $tag->location_id) === true;
        if (! $huidRequired) {
            return;
        }

        if ($tag->item->huid_exempt) {
            return;
        }

        if (strtoupper($tag->purity->metal->code) !== 'GOLD') {
            return;
        }

        if ($tag->huid === null || trim($tag->huid) === '') {
            throw ApiException::unprocessable(
                "HUID hallmarking is mandatory for gold tag '{$tag->tag_no}' at this location.",
                'HUID_REQUIRED',
                ['huid' => ['A 6-character HUID is required before selling this gold tag.']],
            );
        }
    }

    private function normalizeHuid(?string $raw): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        $normalized = strtoupper(trim($raw));
        if (preg_match(self::HUID_PATTERN, $normalized) !== 1) {
            throw ApiException::unprocessable(
                'HUID must be exactly 6 alphanumeric characters.',
                'INVALID_HUID',
                ['huid' => ['HUID must be exactly 6 letters or digits (A-Z, 0-9).']],
            );
        }

        return $normalized;
    }

    private function assertActiveHuidAvailable(string $huid, ?int $excludeTagId = null): void
    {
        $exists = Tag::query()
            ->withoutAreaScope()
            ->where('active_huid', $huid)
            ->when($excludeTagId !== null, static fn ($q) => $q->whereKeyNot($excludeTagId))
            ->exists();

        if ($exists) {
            throw ApiException::unprocessable(
                "HUID '{$huid}' is already assigned to another active tag.",
                'DUPLICATE_ACTIVE_HUID',
                ['huid' => ["HUID '{$huid}' must be unique among active tags."]],
            );
        }
    }

    private function rethrowUniqueViolation(QueryException $e, string $tagNo, ?string $huid): void
    {
        $message = $e->getMessage();
        if (str_contains($message, 'tags_tag_no_unique')) {
            throw ApiException::unprocessable(
                "Tag number '{$tagNo}' already exists.",
                'DUPLICATE_TAG_NO',
                ['tag_no' => ["Tag number '{$tagNo}' is already in use."]],
            );
        }

        if ($huid !== null && str_contains($message, 'tags_active_huid_unique')) {
            throw ApiException::unprocessable(
                "HUID '{$huid}' is already assigned to another active tag.",
                'DUPLICATE_ACTIVE_HUID',
                ['huid' => ["HUID '{$huid}' must be unique among active tags."]],
            );
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: int, 1: int, 2: int, 3: Weight, 4: Weight, 5: Weight}
     */
    private function validateLoosePayload(array $data): array
    {
        $itemId = (int) $data['item_id'];
        $purityId = (int) $data['purity_id'];
        $pcs = isset($data['pcs']) ? max(0, (int) $data['pcs']) : 0;

        $grossWt = Weight::of(DecimalMath::assertDecimalString($data['gross_wt'] ?? '0.000', 'gross_wt', 3, '0.000'));
        $netWt = Weight::of(DecimalMath::assertDecimalString($data['net_wt'] ?? $grossWt->value(), 'net_wt', 3, '0.000'));
        $purity = Purity::query()->whereKey($purityId)->firstOrFail();

        $fineWt = isset($data['fine_wt']) && is_string($data['fine_wt'])
            ? Weight::of(DecimalMath::assertDecimalString($data['fine_wt'], 'fine_wt', 3, '0.000'))
            : $netWt->fineFor(PurityValue::of($purity->percent, 'purity_percent'));

        if ($pcs === 0 && ! $grossWt->isPositive() && ! $netWt->isPositive() && ! $fineWt->isPositive()) {
            throw ApiException::unprocessable(
                'Loose stock movement must specify a positive weight or piece count.',
                'INVALID_WEIGHT',
            );
        }

        return [$itemId, $purityId, $pcs, $grossWt, $netWt, $fineWt];
    }

    private function bucketKey(int $itemId, int $purityId, int $locationId, int $departmentId, ?int $holderPartyId): string
    {
        return sprintf('%d:%d:%d:%d:%d', $itemId, $purityId, $locationId, $departmentId, $holderPartyId ?? 0);
    }

    private function normalizeTimestamp(DateTimeInterface|string|null $value): Carbon
    {
        if ($value instanceof DateTimeInterface) {
            return Carbon::instance($value)->utc();
        }

        if (is_string($value) && trim($value) !== '') {
            return Carbon::parse(trim($value), self::TIMEZONE)->utc();
        }

        return Carbon::now('UTC');
    }
}
