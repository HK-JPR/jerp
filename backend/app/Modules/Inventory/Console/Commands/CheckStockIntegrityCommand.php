<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Console\Commands;

use App\Modules\Inventory\Services\StockService;
use Illuminate\Console\Command;

final class CheckStockIntegrityCommand extends Command
{
    protected $signature = 'stock:check-integrity {--rebuild : Rebuild stock_balances from stock_movements}';

    protected $description = 'Verify that stock_balances matches the exact sum of append-only stock_movements.';

    public function handle(StockService $stockService): int
    {
        if ($this->option('rebuild')) {
            $result = $stockService->rebuildBalances();
            $this->info("Rebuilt {$result['buckets']} stock balance bucket(s) from movement history.");

            return self::SUCCESS;
        }

        $discrepancies = $stockService->reconcileBalances();
        if ($discrepancies === []) {
            $this->info('All stock balances match movement history.');

            return self::SUCCESS;
        }

        $this->error(sprintf('Found %d stock balance discrepancy/discrepancies.', count($discrepancies)));
        foreach ($discrepancies as $item) {
            $this->line(sprintf(' - [%s] %s', $item['type'], $item['bucket']));
        }

        return self::FAILURE;
    }
}
