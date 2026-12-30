<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('settings', static function (Blueprint $table): void {
            $table->id();
            $table->string('key', 100);
            $table->foreignId('location_id')
                ->nullable()
                ->constrained('locations')
                ->restrictOnDelete();
            // MySQL treats NULL values as distinct in UNIQUE indexes; store 0 for company-wide rows.
            $table->unsignedBigInteger('location_key')->storedAs('COALESCE(location_id, 0)');
            $table->json('value');
            $table->date('effective_from');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(
                ['key', 'location_key', 'effective_from'],
                'settings_key_location_effective_unique',
            );
            $table->index(['key', 'effective_from'], 'settings_key_effective_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
