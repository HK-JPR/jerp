<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('tag_stones', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tag_id')->constrained('tags')->restrictOnDelete();
            $table->foreignId('stone_id')->constrained('stones')->restrictOnDelete();
            $table->unsignedInteger('pcs')->default(1);
            $table->decimal('carat', 10, 3)->default('0.000');
            $table->decimal('rate', 12, 2)->default('0.00');
            $table->decimal('amount', 14, 2)->default('0.00');
            $table->string('certificate_no', 64)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('tag_id', 'tag_stones_tag_index');
            $table->index('stone_id', 'tag_stones_stone_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tag_stones');
    }
};
