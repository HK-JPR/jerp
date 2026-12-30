<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('document_lines', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_id')->constrained('documents')->restrictOnDelete();
            // Cross-table FKs to tags (Phase 2) and items/purities (P1.10) added when those tables exist.
            $table->unsignedBigInteger('tag_id')->nullable();
            $table->unsignedBigInteger('item_id');
            $table->unsignedBigInteger('purity_id');
            $table->unsignedInteger('pcs')->default(1);
            $table->decimal('gross_wt', 12, 3)->default('0.000');
            $table->decimal('stone_wt', 12, 3)->default('0.000');
            $table->decimal('net_wt', 12, 3)->default('0.000');
            $table->decimal('fine_wt', 12, 3)->default('0.000');
            $table->decimal('rate', 12, 2)->default('0.00');
            $table->decimal('wastage_percent', 6, 3)->default('0.000');
            $table->string('making_type', 24)->nullable();
            $table->decimal('making_value', 12, 2)->default('0.00');
            $table->decimal('making_amount', 14, 2)->default('0.00');
            $table->decimal('metal_amount', 14, 2)->default('0.00');
            $table->decimal('stone_amount', 14, 2)->default('0.00');
            $table->decimal('other_amount', 14, 2)->default('0.00');
            $table->decimal('discount', 14, 2)->default('0.00');
            $table->decimal('taxable', 14, 2)->default('0.00');
            $table->decimal('tax_rate', 6, 3)->default('0.000');
            $table->decimal('cgst', 14, 2)->default('0.00');
            $table->decimal('sgst', 14, 2)->default('0.00');
            $table->decimal('igst', 14, 2)->default('0.00');
            $table->decimal('line_total', 14, 2)->default('0.00');
            $table->string('huid', 6)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('document_id', 'document_lines_document_index');
            $table->index('tag_id', 'document_lines_tag_index');
            $table->index('item_id', 'document_lines_item_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_lines');
    }
};
