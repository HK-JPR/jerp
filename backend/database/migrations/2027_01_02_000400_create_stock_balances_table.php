<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('stock_balances', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignId('purity_id')->constrained('purities')->restrictOnDelete();
            $table->foreignId('location_id')->constrained('locations')->restrictOnDelete();
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->foreignId('holder_party_id')->nullable()->constrained('parties')->restrictOnDelete();
            // MySQL treats NULL values as distinct in UNIQUE indexes; store 0 for shop-floor stock.
            $table->unsignedBigInteger('holder_party_key')->storedAs('COALESCE(holder_party_id, 0)');
            $table->integer('pcs')->default(0);
            $table->decimal('gross_wt', 12, 3)->default('0.000');
            $table->decimal('net_wt', 12, 3)->default('0.000');
            $table->decimal('fine_wt', 12, 3)->default('0.000');
            $table->timestamps();

            $table->unique(
                ['item_id', 'purity_id', 'location_id', 'department_id', 'holder_party_key'],
                'stock_balances_bucket_unique',
            );
            $table->index(['location_id', 'department_id'], 'stock_balances_area_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_balances');
    }
};
