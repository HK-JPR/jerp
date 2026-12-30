<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('metals', static function (Blueprint $table): void {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 60)->unique();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('is_active', 'metals_is_active_index');
        });

        Schema::create('purities', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('metal_id')->constrained('metals')->restrictOnDelete();
            $table->string('name', 40);
            $table->decimal('percent', 6, 3);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['metal_id', 'name'], 'purities_metal_name_unique');
            $table->index(['metal_id', 'is_active'], 'purities_metal_active_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purities');
        Schema::dropIfExists('metals');
    }
};
