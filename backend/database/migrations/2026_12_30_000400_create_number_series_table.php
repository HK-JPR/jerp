<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('number_series', static function (Blueprint $table): void {
            $table->id();
            $table->string('doc_type', 50);
            $table->foreignId('location_id')
                ->constrained('locations')
                ->restrictOnDelete();
            $table->string('fin_year', 7);
            $table->string('prefix', 12);
            $table->unsignedBigInteger('next_number')->default(1);
            $table->unsignedTinyInteger('padding')->default(5);
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(
                ['doc_type', 'location_id', 'fin_year'],
                'number_series_doc_location_fy_unique',
            );
            $table->index(['location_id', 'fin_year'], 'number_series_location_fy_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('number_series');
    }
};
