<?php

declare(strict_types=1);

namespace App\Modules\Core\Settings\Services;

use App\Models\User;
use App\Modules\Core\Audit\Services\AuditService;
use App\Modules\Core\Organization\Models\Company;
use App\Modules\Core\Settings\Models\NumberSeries;
use App\Modules\Core\Settings\Support\DocTypeRegistry;
use App\Support\Exceptions\ApiException;
use App\Support\India\FinancialYear;
use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class NumberSeriesService
{
    /**
     * @var list<string>
     */
    private const ALLOWED_SORTS = ['doc_type', 'fin_year', 'prefix', 'next_number', 'padding', 'updated_at'];

    public function __construct(
        private readonly AuditService $auditService,
    ) {
    }

    /**
     * @param  array<string, mixed>  $params
     * @return LengthAwarePaginator<int, NumberSeries>
     */
    public function list(array $params): LengthAwarePaginator
    {
        $query = NumberSeries::query()->with('location:id,code,name');

        $search = isset($params['search']) && is_string($params['search']) ? trim($params['search']) : '';
        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $like = '%'.$escaped.'%';
            $query->where(static function (Builder $builder) use ($like): void {
                $builder->where('prefix', 'like', $like)
                    ->orWhere('doc_type', 'like', $like)
                    ->orWhere('fin_year', 'like', $like);
            });
        }

        $filters = isset($params['filter']) && is_array($params['filter']) ? $params['filter'] : [];

        if (isset($filters['doc_type']) && is_string($filters['doc_type']) && trim($filters['doc_type']) !== '') {
            $query->where('doc_type', trim($filters['doc_type']));
        }

        if (isset($filters['location_id']) && is_numeric($filters['location_id'])) {
            $query->where('location_id', (int) $filters['location_id']);
        }

        if (isset($filters['fin_year']) && is_string($filters['fin_year']) && trim($filters['fin_year']) !== '') {
            $query->where('fin_year', trim($filters['fin_year']));
        }

        $sortRaw = isset($params['sort']) && is_string($params['sort']) ? trim($params['sort']) : 'doc_type';
        $direction = str_starts_with($sortRaw, '-') ? 'desc' : 'asc';
        $column = ltrim($sortRaw, '-');
        if (! in_array($column, self::ALLOWED_SORTS, true)) {
            $column = 'doc_type';
            $direction = 'asc';
        }
        $query->orderBy($column, $direction)->orderBy('id');

        $perPage = isset($params['per_page']) ? (int) $params['per_page'] : 50;
        $perPage = max(1, min(200, $perPage));

        return $query->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): NumberSeries
    {
        $docType = (string) $data['doc_type'];
        $locationId = (int) $data['location_id'];
        $finYear = trim((string) $data['fin_year']);
        $prefix = strtoupper(trim((string) $data['prefix']));
        $nextNumber = (int) ($data['next_number'] ?? 1);
        $padding = (int) ($data['padding'] ?? 5);

        DocTypeRegistry::getOrFail($docType);
        $this->assertValidFinYear($finYear);
        $this->assertLengthFits($docType, $prefix, $padding);

        if (
            NumberSeries::query()
                ->where('doc_type', $docType)
                ->where('location_id', $locationId)
                ->where('fin_year', $finYear)
                ->exists()
        ) {
            throw ApiException::conflict(
                'A number series already exists for this document type, location, and financial year.',
                'NUMBER_SERIES_DUPLICATE',
            );
        }

        $audit = $this->auditService;

        return DB::transaction(static function () use ($docType, $locationId, $finYear, $prefix, $nextNumber, $padding, $actor, $audit): NumberSeries {
            $created = NumberSeries::query()->create([
                'doc_type' => $docType,
                'location_id' => $locationId,
                'fin_year' => $finYear,
                'prefix' => $prefix,
                'next_number' => $nextNumber,
                'padding' => $padding,
                'version' => 1,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $created->load('location:id,code,name');

            $audit->record(
                action: 'number_series.created',
                entity: 'number_series',
                entityId: $created->id,
                new: [
                    'doc_type' => $created->doc_type,
                    'location_id' => $created->location_id,
                    'fin_year' => $created->fin_year,
                    'prefix' => $created->prefix,
                    'next_number' => $created->next_number,
                    'padding' => $created->padding,
                ],
                actor: $actor,
                locationId: $created->location_id,
            );

            return $created;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(NumberSeries $series, array $data, User $actor): NumberSeries
    {
        $expectedVersion = (int) $data['version'];
        $prefix = strtoupper(trim((string) $data['prefix']));
        $nextNumber = (int) $data['next_number'];
        $padding = (int) $data['padding'];

        $this->assertLengthFits($series->doc_type, $prefix, $padding);

        $audit = $this->auditService;

        return DB::transaction(static function () use ($series, $expectedVersion, $prefix, $nextNumber, $padding, $actor, $audit): NumberSeries {
            $locked = NumberSeries::query()->whereKey($series->id)->lockForUpdate()->firstOrFail();

            if ($locked->version !== $expectedVersion) {
                throw ApiException::conflict(
                    'Number series was updated by another user. Reload the latest version and try again.',
                    'VERSION_CONFLICT',
                );
            }

            $old = [
                'prefix' => $locked->prefix,
                'next_number' => $locked->next_number,
                'padding' => $locked->padding,
            ];

            $locked->forceFill([
                'prefix' => $prefix,
                'next_number' => $nextNumber,
                'padding' => $padding,
                'version' => $locked->version + 1,
                'updated_by' => $actor->id,
            ])->save();

            $locked->load('location:id,code,name');

            $audit->record(
                action: 'number_series.updated',
                entity: 'number_series',
                entityId: $locked->id,
                old: $old,
                new: [
                    'prefix' => $locked->prefix,
                    'next_number' => $locked->next_number,
                    'padding' => $locked->padding,
                ],
                actor: $actor,
                locationId: $locked->location_id,
            );

            return $locked;
        });
    }

    /**
     * Atomically allocate and increment the next document number under a row lock.
     * Intended to be called inside the document posting transaction (docs/06-configuration.md).
     */
    public function nextNumber(string $docType, int $locationId, DateTimeInterface|string $docDate): string
    {
        DocTypeRegistry::getOrFail($docType);

        $startMonth = (int) (Company::query()->value('financial_year_start_month') ?? FinancialYear::DEFAULT_START_MONTH);
        $finYear = FinancialYear::fromDate($docDate, $startMonth);

        return DB::transaction(static function () use ($docType, $locationId, $finYear): string {
            $series = NumberSeries::query()
                ->where('doc_type', $docType)
                ->where('location_id', $locationId)
                ->where('fin_year', $finYear)
                ->lockForUpdate()
                ->first();

            if ($series === null) {
                throw ApiException::unprocessable(
                    "No number series configured for '{$docType}' at location #{$locationId} in financial year {$finYear}.",
                    'NUMBER_SERIES_MISSING',
                    ['number_series' => ["Configure a series for {$docType} ({$finYear}) before posting."]],
                );
            }

            $sequence = $series->next_number;
            if (strlen((string) $sequence) > $series->padding) {
                throw ApiException::unprocessable(
                    "Number series sequence {$sequence} exceeds configured padding of {$series->padding} digits.",
                    'NUMBER_SERIES_OVERFLOW',
                    ['next_number' => ['Increase padding or configure a new prefix for this series.']],
                );
            }

            $formatted = $series->formatNumber($sequence);

            if (
                DocTypeRegistry::isGstDocument($docType)
                && strlen($formatted) > DocTypeRegistry::GST_MAX_NUMBER_LENGTH
            ) {
                throw ApiException::unprocessable(
                    'Generated GST document number exceeds the maximum length of 16 characters.',
                    'NUMBER_SERIES_GST_LENGTH_EXCEEDED',
                    ['prefix' => ['GST document numbers must not exceed 16 characters.']],
                );
            }

            $series->forceFill([
                'next_number' => $sequence + 1,
            ])->save();

            return $formatted;
        });
    }

    private function assertValidFinYear(string $finYear): void
    {
        if (! FinancialYear::isValid($finYear)) {
            throw ApiException::unprocessable(
                'Financial year must use YYYY-YY format (for example, 2026-27).',
                'VALIDATION_ERROR',
                ['fin_year' => ['Financial year must be in YYYY-YY format with consecutive years.']],
            );
        }
    }

    private function assertLengthFits(string $docType, string $prefix, int $padding): void
    {
        if (
            DocTypeRegistry::isGstDocument($docType)
            && (strlen($prefix) + $padding) > DocTypeRegistry::GST_MAX_NUMBER_LENGTH
        ) {
            $max = DocTypeRegistry::GST_MAX_NUMBER_LENGTH;

            throw ApiException::unprocessable(
                "GST document numbers cannot exceed {$max} characters (prefix length + padding).",
                'NUMBER_SERIES_GST_LENGTH_EXCEEDED',
                ['prefix' => ["Prefix length plus padding must be at most {$max} characters for GST documents."]],
            );
        }
    }
}
