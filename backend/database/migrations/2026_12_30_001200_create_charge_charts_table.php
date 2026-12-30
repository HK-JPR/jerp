<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('charge_charts', static function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100)->unique();
            // Cross-table FK to parties is added in P1.11 once parties exists.
            $table->unsignedBigInteger('party_id')->nullable();
            $table->json('rules');
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('party_id', 'charge_charts_party_index');
            $table->index('is_active', 'charge_charts_is_active_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('charge_charts');
    }
};
