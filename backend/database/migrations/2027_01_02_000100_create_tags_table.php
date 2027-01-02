<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('tags', static function (Blueprint $table): void {
            $table->id();
            $table->string('tag_no', 64)->unique('tags_tag_no_unique');
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            // Deferred FK to designs table (Phase 2/6) when designs master lands.
            $table->unsignedBigInteger('design_id')->nullable();
            $table->foreignId('purity_id')->constrained('purities')->restrictOnDelete();
            $table->string('huid', 6)->nullable();
            // MySQL treats NULL as distinct in UNIQUE indexes; enforce HUID uniqueness among active tags only.
            $table->string('active_huid', 6)->nullable()->storedAs(
                "CASE WHEN status IN ('in_stock', 'reserved', 'on_approval', 'in_transit', 'with_karigar') THEN huid ELSE NULL END",
            );
            $table->decimal('gross_wt', 12, 3);
            $table->decimal('stone_wt', 12, 3)->default('0.000');
            $table->decimal('net_wt', 12, 3);
            $table->decimal('fine_wt', 12, 3);
            $table->unsignedInteger('pcs')->default(1);
            $table->string('size', 32)->nullable();
            $table->string('status', 24)->default('in_stock');
            $table->foreignId('reserved_document_id')->nullable()->constrained('documents')->restrictOnDelete();
            $table->foreignId('location_id')->constrained('locations')->restrictOnDelete();
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->foreignId('holder_party_id')->nullable()->constrained('parties')->restrictOnDelete();
            $table->decimal('cost_metal', 14, 2)->default('0.00');
            $table->decimal('cost_making', 14, 2)->default('0.00');
            $table->decimal('cost_stone', 14, 2)->default('0.00');
            $table->decimal('cost_other', 14, 2)->default('0.00');
            $table->string('cost_code', 32)->nullable();
            $table->string('image', 255)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique('active_huid', 'tags_active_huid_unique');
            $table->index(['location_id', 'department_id', 'status'], 'tags_area_status_index');
            $table->index(['item_id', 'purity_id', 'status'], 'tags_item_purity_status_index');
            $table->index('holder_party_id', 'tags_holder_party_index');
            $table->index('reserved_document_id', 'tags_reserved_document_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tags');
    }
};
