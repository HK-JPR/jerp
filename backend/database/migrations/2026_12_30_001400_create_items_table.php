<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('items', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('category_id')->constrained('categories')->restrictOnDelete();
            $table->string('code', 32)->nullable()->unique();
            $table->string('name', 100);
            $table->string('unit', 16);
            $table->string('stock_type', 16);
            $table->foreignId('default_making_chart_id')->nullable()->constrained('charge_charts')->restrictOnDelete();
            $table->boolean('huid_exempt')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['category_id', 'name'], 'items_category_name_unique');
            $table->index(['stock_type', 'is_active'], 'items_stock_type_active_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('items');
    }
};
