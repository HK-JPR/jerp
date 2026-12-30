<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('tax_codes', static function (Blueprint $table): void {
            $table->id();
            $table->string('code', 24);
            $table->string('name', 80);
            $table->decimal('rate', 6, 3);
            $table->date('effective_from');
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['code', 'effective_from'], 'tax_codes_code_effective_unique');
            $table->index(['code', 'effective_from', 'is_active'], 'tax_codes_lookup_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_codes');
    }
};
