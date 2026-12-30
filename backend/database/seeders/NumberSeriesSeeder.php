<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Core\Organization\Models\Company;
use App\Modules\Core\Organization\Models\Location;
use App\Modules\Core\Settings\Models\NumberSeries;
use App\Support\India\FinancialYear;
use Illuminate\Database\Seeder;

class NumberSeriesSeeder extends Seeder
{
    /**
     * @var list<array{doc_type: string, stem: string, padding: int}>
     */
    private const DEFAULT_SERIES = [
        ['doc_type' => 'sales_invoice', 'stem' => 'SI', 'padding' => 5],
        ['doc_type' => 'estimate', 'stem' => 'EST', 'padding' => 5],
        ['doc_type' => 'sales_return', 'stem' => 'SR', 'padding' => 5],
        ['doc_type' => 'purchase_bill', 'stem' => 'PB', 'padding' => 5],
        ['doc_type' => 'stock_transfer', 'stem' => 'ST', 'padding' => 5],
        ['doc_type' => 'voucher', 'stem' => 'JV', 'padding' => 5],
    ];

    public function run(): void
    {
        $startMonth = (int) (Company::query()->value('financial_year_start_month') ?? FinancialYear::DEFAULT_START_MONTH);
        $finYear = FinancialYear::current($startMonth);

        $locations = Location::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        foreach ($locations as $location) {
            $locCode = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $location->code) ?? 'LOC', 0, 4));

            foreach (self::DEFAULT_SERIES as $spec) {
                $prefix = "{$spec['stem']}/{$locCode}/";

                NumberSeries::query()->firstOrCreate(
                    [
                        'doc_type' => $spec['doc_type'],
                        'location_id' => $location->id,
                        'fin_year' => $finYear,
                    ],
                    [
                        'prefix' => $prefix,
                        'next_number' => 1,
                        'padding' => $spec['padding'],
                        'version' => 1,
                    ],
                );
            }
        }
    }
}
