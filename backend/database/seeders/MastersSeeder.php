<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Masters\Models\Category;
use App\Modules\Masters\Models\ChargeChart;
use App\Modules\Masters\Models\Item;
use App\Modules\Masters\Models\Metal;
use App\Modules\Masters\Models\PaymentMode;
use App\Modules\Masters\Models\Purity;
use App\Modules\Masters\Models\Stone;
use App\Modules\Masters\Models\TaxCode;
use Illuminate\Database\Seeder;

class MastersSeeder extends Seeder
{
    public function run(): void
    {
        // Metals
        $gold = Metal::query()->firstOrCreate(['code' => 'GOLD'], ['name' => 'Gold', 'is_active' => true, 'version' => 1]);
        $silver = Metal::query()->firstOrCreate(['code' => 'SILVER'], ['name' => 'Silver', 'is_active' => true, 'version' => 1]);
        $platinum = Metal::query()->firstOrCreate(['code' => 'PLATINUM'], ['name' => 'Platinum', 'is_active' => true, 'version' => 1]);

        // Purities
        $purities = [
            [$gold->id, '24K', '99.900'],
            [$gold->id, '22K', '91.600'],
            [$gold->id, '18K', '75.000'],
            [$gold->id, '14K', '58.500'],
            [$silver->id, '999 Fine', '99.900'],
            [$silver->id, '925 Sterling', '92.500'],
            [$platinum->id, '950 Platinum', '95.000'],
        ];
        foreach ($purities as [$metalId, $name, $percent]) {
            Purity::query()->firstOrCreate(
                ['metal_id' => $metalId, 'name' => $name],
                ['percent' => $percent, 'is_active' => true, 'version' => 1],
            );
        }

        // Effective-dated Tax Codes
        $gst3 = TaxCode::query()->firstOrCreate(
            ['code' => 'GST3', 'effective_from' => '2017-07-01'],
            ['name' => 'Jewellery GST 3%', 'rate' => '3.000', 'is_active' => true, 'version' => 1],
        );
        TaxCode::query()->firstOrCreate(
            ['code' => 'GST5', 'effective_from' => '2017-07-01'],
            ['name' => 'Job Work GST 5%', 'rate' => '5.000', 'is_active' => true, 'version' => 1],
        );
        TaxCode::query()->firstOrCreate(
            ['code' => 'GST0', 'effective_from' => '2017-07-01'],
            ['name' => 'Exempt / Nil Rated', 'rate' => '0.000', 'is_active' => true, 'version' => 1],
        );
        TaxCode::query()->firstOrCreate(
            ['code' => 'GST18', 'effective_from' => '2017-07-01'],
            ['name' => 'Services / Packaging 18%', 'rate' => '18.000', 'is_active' => true, 'version' => 1],
        );

        // Charge Charts
        $stdGoldChart = ChargeChart::query()->firstOrCreate(
            ['name' => 'Standard Gold Per-Gram'],
            [
                'rules' => [
                    'making_type' => 'per_gram',
                    'making_value' => '800.00',
                    'wastage_percent' => '0.000',
                    'slabs' => [],
                ],
                'is_active' => true,
                'version' => 1,
            ],
        );
        $antiqueChart = ChargeChart::query()->firstOrCreate(
            ['name' => 'Antique / Temple Jewellery'],
            [
                'rules' => [
                    'making_type' => 'percent_of_metal',
                    'making_value' => '14.00',
                    'wastage_percent' => '4.000',
                    'slabs' => [],
                ],
                'is_active' => true,
                'version' => 1,
            ],
        );
        ChargeChart::query()->firstOrCreate(
            ['name' => 'Lightweight Fixed Piece'],
            [
                'rules' => [
                    'making_type' => 'per_piece',
                    'making_value' => '1500.00',
                    'wastage_percent' => '0.000',
                    'slabs' => [],
                ],
                'is_active' => true,
                'version' => 1,
            ],
        );

        // Categories
        $goldRoot = Category::query()->firstOrCreate(
            ['parent_id' => null, 'name' => 'Gold Jewellery'],
            ['metal_id' => $gold->id, 'hsn_code' => '7113', 'tax_code_id' => $gst3->id, 'allowed_loss_percent' => '1.500', 'is_active' => true, 'version' => 1],
        );
        $goldRings = Category::query()->firstOrCreate(
            ['parent_id' => $goldRoot->id, 'name' => 'Gold Rings'],
            ['metal_id' => $gold->id, 'hsn_code' => '7113', 'tax_code_id' => $gst3->id, 'allowed_loss_percent' => '1.500', 'is_active' => true, 'version' => 1],
        );
        $goldChains = Category::query()->firstOrCreate(
            ['parent_id' => $goldRoot->id, 'name' => 'Gold Chains'],
            ['metal_id' => $gold->id, 'hsn_code' => '7113', 'tax_code_id' => $gst3->id, 'allowed_loss_percent' => '1.000', 'is_active' => true, 'version' => 1],
        );
        Category::query()->firstOrCreate(
            ['parent_id' => $goldRoot->id, 'name' => 'Gold Bangles'],
            ['metal_id' => $gold->id, 'hsn_code' => '7113', 'tax_code_id' => $gst3->id, 'allowed_loss_percent' => '1.500', 'is_active' => true, 'version' => 1],
        );
        $goldNecklaces = Category::query()->firstOrCreate(
            ['parent_id' => $goldRoot->id, 'name' => 'Gold Necklaces'],
            ['metal_id' => $gold->id, 'hsn_code' => '7113', 'tax_code_id' => $gst3->id, 'allowed_loss_percent' => '2.000', 'is_active' => true, 'version' => 1],
        );
        Category::query()->firstOrCreate(
            ['parent_id' => null, 'name' => 'Silver Jewellery'],
            ['metal_id' => $silver->id, 'hsn_code' => '7113', 'tax_code_id' => $gst3->id, 'allowed_loss_percent' => '2.000', 'is_active' => true, 'version' => 1],
        );
        Category::query()->firstOrCreate(
            ['parent_id' => null, 'name' => 'Diamond Jewellery'],
            ['metal_id' => $gold->id, 'hsn_code' => '7113', 'tax_code_id' => $gst3->id, 'allowed_loss_percent' => '1.500', 'is_active' => true, 'version' => 1],
        );
        $looseDiamonds = Category::query()->firstOrCreate(
            ['parent_id' => null, 'name' => 'Loose Diamonds'],
            ['metal_id' => null, 'hsn_code' => '7102', 'tax_code_id' => $gst3->id, 'allowed_loss_percent' => '0.000', 'is_active' => true, 'version' => 1],
        );

        // Items
        Item::query()->firstOrCreate(
            ['category_id' => $goldRings->id, 'name' => '22K Gold Ring'],
            ['code' => 'GR22', 'unit' => 'gram', 'stock_type' => 'tagged', 'default_making_chart_id' => $stdGoldChart->id, 'huid_exempt' => false, 'is_active' => true, 'version' => 1],
        );
        Item::query()->firstOrCreate(
            ['category_id' => $goldChains->id, 'name' => '22K Gold Chain'],
            ['code' => 'GC22', 'unit' => 'gram', 'stock_type' => 'tagged', 'default_making_chart_id' => $stdGoldChart->id, 'huid_exempt' => false, 'is_active' => true, 'version' => 1],
        );
        Item::query()->firstOrCreate(
            ['category_id' => $goldNecklaces->id, 'name' => 'Kundan Necklace'],
            ['code' => 'KN22', 'unit' => 'gram', 'stock_type' => 'tagged', 'default_making_chart_id' => $antiqueChart->id, 'huid_exempt' => true, 'is_active' => true, 'version' => 1],
        );
        Item::query()->firstOrCreate(
            ['category_id' => $goldRoot->id, 'name' => 'Gold Bullion Bar'],
            ['code' => 'GBUL', 'unit' => 'gram', 'stock_type' => 'loose', 'default_making_chart_id' => null, 'huid_exempt' => true, 'is_active' => true, 'version' => 1],
        );
        Item::query()->firstOrCreate(
            ['category_id' => $looseDiamonds->id, 'name' => 'Solitaire Diamond'],
            ['code' => 'SDIA', 'unit' => 'carat', 'stock_type' => 'stone', 'default_making_chart_id' => null, 'huid_exempt' => true, 'is_active' => true, 'version' => 1],
        );

        // Stones
        $stones = [
            ['Round Brilliant Diamond', 'diamond', 'carat', '4000.00'],
            ['Emerald', 'precious', 'carat', '2500.00'],
            ['Ruby', 'precious', 'carat', '3000.00'],
            ['South Sea Pearl', 'pearl', 'piece', '800.00'],
        ];
        foreach ($stones as [$name, $type, $unit, $rate]) {
            Stone::query()->firstOrCreate(
                ['name' => $name],
                ['type' => $type, 'unit' => $unit, 'rate' => $rate, 'is_active' => true, 'version' => 1],
            );
        }

        // Payment Modes
        $modes = [
            ['CASH', 'Cash', true, false],
            ['CARD', 'Card', false, true],
            ['UPI', 'UPI', false, true],
            ['BANK', 'Bank Transfer / NEFT', false, true],
            ['CHEQUE', 'Cheque', false, true],
            ['OLD_GOLD', 'Old Gold Exchange', false, false],
        ];
        foreach ($modes as [$code, $name, $isCash, $requiresRef]) {
            PaymentMode::query()->firstOrCreate(
                ['code' => $code],
                ['name' => $name, 'is_cash' => $isCash, 'requires_reference' => $requiresRef, 'is_active' => true, 'version' => 1],
            );
        }
    }
}
