<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Masters\Models\Metal;
use App\Modules\Masters\Models\MetalRate;
use App\Modules\Masters\Models\Party;
use App\Modules\Masters\Models\Purity;
use App\Modules\Masters\Services\MetalRateService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class PartiesAndRatesSeeder extends Seeder
{
    public function run(): void
    {
        $owner = User::query()->orderBy('id')->first();
        $ownerId = $owner?->id;

        // Sample shared parties
        $parties = [
            [
                'code' => 'PTY-0001',
                'name' => 'Meera Deshmukh',
                'mobile' => '+919820112233',
                'email' => 'meera.deshmukh@example.in',
                'types' => ['customer'],
                'state_code' => '27',
                'gstin' => null,
                'pan' => 'ABCDE1234F',
                'address' => '14 Pali Hill, Bandra West, Mumbai',
                'credit_limit_money' => '250000.00',
                'credit_limit_fine' => null,
            ],
            [
                'code' => 'PTY-0002',
                'name' => 'Rohan Kulkarni',
                'mobile' => '+919823445566',
                'email' => 'rohan.kulkarni@example.in',
                'types' => ['customer'],
                'state_code' => '27',
                'gstin' => null,
                'pan' => null,
                'address' => '7 Prabhat Road, Pune',
                'credit_limit_money' => '50000.00',
                'credit_limit_fine' => null,
            ],
            [
                'code' => 'PTY-0003',
                'name' => 'Zaveri Bullion House',
                'mobile' => '+912222419900',
                'email' => 'desk@zaveribullion.example.in',
                'types' => ['supplier'],
                'state_code' => '27',
                'gstin' => '27AAACZ1234K1Z5',
                'pan' => 'AAACZ1234K',
                'address' => '108 Zaveri Bazaar, Kalbadevi, Mumbai',
                'credit_limit_money' => '5000000.00',
                'credit_limit_fine' => '500.000',
            ],
            [
                'code' => 'PTY-0004',
                'name' => 'Ramesh Karigar Workshop',
                'mobile' => '+919879001122',
                'email' => null,
                'types' => ['karigar'],
                'state_code' => '24',
                'gstin' => null,
                'pan' => 'BCHPK5678L',
                'address' => '22 Soni Bazaar, Rajkot',
                'credit_limit_money' => '100000.00',
                'credit_limit_fine' => '150.000',
            ],
            [
                'code' => 'PTY-0005',
                'name' => 'Jaipur Heritage Ornaments',
                'mobile' => '+911412567890',
                'email' => 'trade@jaipurheritage.example.in',
                'types' => ['customer', 'supplier'],
                'state_code' => '08',
                'gstin' => '08AABCJ4321M1Z2',
                'pan' => 'AABCJ4321M',
                'address' => '45 Johari Bazaar, Jaipur',
                'credit_limit_money' => '1500000.00',
                'credit_limit_fine' => '250.000',
            ],
        ];

        foreach ($parties as $row) {
            if (Party::query()->where('code', $row['code'])->exists()) {
                continue;
            }

            $pan = $row['pan'];
            Party::query()->create([
                'code' => $row['code'],
                'name' => $row['name'],
                'mobile' => $row['mobile'],
                'email' => $row['email'],
                'types' => $row['types'],
                'state_code' => $row['state_code'],
                'gstin' => $row['gstin'],
                'pan_encrypted' => $pan,
                'pan_masked' => $pan !== null ? Party::maskPan($pan) : null,
                'address' => $row['address'],
                'credit_limit_money' => $row['credit_limit_money'],
                'credit_limit_fine' => $row['credit_limit_fine'],
                'is_active' => true,
                'version' => 1,
                'created_by' => $ownerId,
                'updated_by' => $ownerId,
            ]);
        }

        if ($ownerId === null) {
            return;
        }

        // Seed today's company-wide metal rates (idempotent per purity per IST day)
        $todayIst = Carbon::now(MetalRateService::TIMEZONE);
        $dayStartUtc = $todayIst->copy()->startOfDay()->utc();
        $dayEndUtc = $todayIst->copy()->endOfDay()->utc();
        $effectiveUtc = $todayIst->copy()->setTime(10, 0, 0)->utc();
        if ($effectiveUtc->greaterThan(Carbon::now('UTC'))) {
            $effectiveUtc = Carbon::now('UTC');
        }

        $rateSeeds = [
            ['GOLD', '24K', '7680.00', '7480.00'],
            ['GOLD', '22K', '7040.00', '6840.00'],
            ['GOLD', '18K', '5760.00', '5560.00'],
            ['GOLD', '14K', '4490.00', '4290.00'],
            ['SILVER', '999 Fine', '94.00', '88.00'],
            ['SILVER', '925 Sterling', '87.00', '80.00'],
            ['PLATINUM', '950 Platinum', '3180.00', '2980.00'],
        ];

        foreach ($rateSeeds as [$metalCode, $purityName, $saleRate, $buyRate]) {
            $metal = Metal::query()->where('code', $metalCode)->first();
            if (! $metal instanceof Metal) {
                continue;
            }
            $purity = Purity::query()->where('metal_id', $metal->id)->where('name', $purityName)->first();
            if (! $purity instanceof Purity) {
                continue;
            }

            $existsToday = MetalRate::query()
                ->where('purity_id', $purity->id)
                ->whereNull('location_id')
                ->whereBetween('effective_at', [$dayStartUtc, $dayEndUtc])
                ->exists();

            if ($existsToday) {
                continue;
            }

            MetalRate::query()->create([
                'metal_id' => $metal->id,
                'purity_id' => $purity->id,
                'location_id' => null,
                'sale_rate' => $saleRate,
                'buy_rate' => $buyRate,
                'effective_at' => $effectiveUtc,
                'user_id' => $ownerId,
                'created_at' => Carbon::now('UTC'),
            ]);
        }
    }
}
