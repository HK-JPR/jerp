<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('categories', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->restrictOnDelete();
            // MySQL treats NULL values as distinct in UNIQUE indexes; store 0 for root categories.
            $table->unsignedBigInteger('parent_key')->storedAs('COALESCE(parent_id, 0)');
            $table->string('name', 80);
            $table->foreignId('metal_id')->nullable()->constrained('metals')->restrictOnDelete();
            $table->string('hsn_code', 16)->nullable();
            $table->foreignId('tax_code_id')->nullable()->constrained('tax_codes')->restrictOnDelete();
            $table->decimal('allowed_loss_percent', 6, 3)->default('0.000');
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['parent_key', 'name'], 'categories_parent_name_unique');
            $table->index(['metal_id', 'is_active'], 'categories_metal_active_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
