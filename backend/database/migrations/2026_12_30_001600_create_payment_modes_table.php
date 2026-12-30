<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('payment_modes', static function (Blueprint $table): void {
            $table->id();
            $table->string('code', 24)->unique();
            $table->string('name', 60)->unique();
            // Cross-table FK to accounts is added in P1.14 once accounts exists.
            $table->unsignedBigInteger('ledger_account_id')->nullable();
            $table->boolean('is_cash')->default(false);
            $table->boolean('requires_reference')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('ledger_account_id', 'payment_modes_account_index');
            $table->index('is_active', 'payment_modes_is_active_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_modes');
    }
};
