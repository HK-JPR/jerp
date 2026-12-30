<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('stones', static function (Blueprint $table): void {
            $table->id();
            $table->string('name', 80)->unique();
            $table->string('type', 32);
            $table->string('unit', 16);
            $table->decimal('rate', 12, 2)->default('0.00');
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['type', 'is_active'], 'stones_type_active_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stones');
    }
};
