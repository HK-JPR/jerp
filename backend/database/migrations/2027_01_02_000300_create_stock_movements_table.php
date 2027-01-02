<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('stock_movements', static function (Blueprint $table): void {
            $table->id();
            $table->timestamp('occurred_at');
            $table->string('doc_type', 48);
            // Paired with doc_type; intentionally not FK-constrained so system/opening entries work alongside documents.
            $table->unsignedBigInteger('doc_id');
            $table->foreignId('tag_id')->nullable()->constrained('tags')->restrictOnDelete();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignId('purity_id')->constrained('purities')->restrictOnDelete();
            $table->foreignId('from_location_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->foreignId('from_department_id')->nullable()->constrained('departments')->restrictOnDelete();
            $table->foreignId('from_holder_id')->nullable()->constrained('parties')->restrictOnDelete();
            $table->foreignId('to_location_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->foreignId('to_department_id')->nullable()->constrained('departments')->restrictOnDelete();
            $table->foreignId('to_holder_id')->nullable()->constrained('parties')->restrictOnDelete();
            $table->unsignedInteger('pcs')->default(0);
            $table->decimal('gross_wt', 12, 3);
            $table->decimal('net_wt', 12, 3);
            $table->decimal('fine_wt', 12, 3);
            $table->foreignId('reversal_of_id')->nullable()->constrained('stock_movements')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            // Guarantee a movement can never be reversed twice even under concurrent requests.
            $table->unique('reversal_of_id', 'stock_movements_reversal_of_unique');
            $table->index(['doc_type', 'doc_id'], 'stock_movements_doc_index');
            $table->index('tag_id', 'stock_movements_tag_index');
            $table->index(['item_id', 'purity_id', 'occurred_at'], 'stock_movements_item_purity_occurred_index');
            $table->index(['from_location_id', 'from_department_id'], 'stock_movements_from_area_index');
            $table->index(['to_location_id', 'to_department_id'], 'stock_movements_to_area_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
