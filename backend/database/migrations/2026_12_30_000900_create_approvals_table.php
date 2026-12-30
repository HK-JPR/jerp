<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('approvals', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_id')->constrained('documents')->restrictOnDelete();
            $table->foreignId('workflow_version_id')->constrained('workflow_definitions')->restrictOnDelete();
            $table->string('transition_action', 50);
            $table->string('target_status', 32);
            $table->json('rule');
            $table->string('required_role', 100);
            $table->string('status', 20)->default('pending');
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('requested_at');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision', 20)->nullable();
            $table->string('note', 500)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'required_role'], 'approvals_status_role_index');
            $table->index(['document_id', 'status'], 'approvals_document_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approvals');
    }
};
