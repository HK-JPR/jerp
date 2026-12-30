<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('metal_rates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('metal_id')->constrained('metals')->restrictOnDelete();
            $table->foreignId('purity_id')->constrained('purities')->restrictOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->decimal('sale_rate', 12, 2);
            $table->decimal('buy_rate', 12, 2);
            $table->timestamp('effective_at');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['purity_id', 'location_id', 'effective_at'], 'metal_rates_lookup_idx');
            $table->index(['metal_id', 'effective_at'], 'metal_rates_metal_effective_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('metal_rates');
    }
};
