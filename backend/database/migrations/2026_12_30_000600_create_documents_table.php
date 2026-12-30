<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('documents', static function (Blueprint $table): void {
            $table->id();
            $table->string('doc_type', 50);
            $table->string('number', 32)->nullable();
            $table->string('fin_year', 7)->nullable();
            $table->date('doc_date');
            // Cross-table FK to parties is added in P1.11 once parties exists.
            $table->unsignedBigInteger('party_id')->nullable();
            $table->foreignId('location_id')->constrained('locations')->restrictOnDelete();
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->foreignId('to_location_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->foreignId('to_department_id')->nullable()->constrained('departments')->restrictOnDelete();
            $table->string('status', 32)->default('draft');
            $table->foreignId('workflow_version_id')->constrained('workflow_definitions')->restrictOnDelete();
            $table->decimal('subtotal', 14, 2)->default('0.00');
            $table->decimal('discount', 14, 2)->default('0.00');
            $table->decimal('taxable', 14, 2)->default('0.00');
            $table->decimal('tax_total', 14, 2)->default('0.00');
            $table->decimal('round_off', 14, 2)->default('0.00');
            $table->decimal('total', 14, 2)->default('0.00');
            $table->json('rate_snapshot')->nullable();
            $table->json('custom')->nullable();
            $table->string('cancelled_reason', 500)->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['doc_type', 'fin_year', 'number'], 'documents_doc_fy_number_unique');
            $table->index(['location_id', 'department_id', 'doc_date'], 'documents_area_date_index');
            $table->index(['doc_type', 'status', 'doc_date'], 'documents_type_status_date_index');
            $table->index(['party_id', 'doc_date'], 'documents_party_date_index');
            $table->index(['to_location_id', 'to_department_id'], 'documents_to_area_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};
