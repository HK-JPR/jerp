<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('parties', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 24)->unique();
            $table->string('name', 120);
            $table->string('mobile', 20)->nullable()->index();
            $table->string('email', 120)->nullable();
            $table->json('types');
            $table->string('state_code', 2)->nullable()->index();
            $table->string('gstin', 15)->nullable()->index();
            $table->text('pan_encrypted')->nullable();
            $table->string('pan_masked', 16)->nullable();
            $table->string('address', 500)->nullable();
            $table->decimal('credit_limit_money', 14, 2)->nullable();
            $table->decimal('credit_limit_fine', 12, 3)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['name', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parties');
    }
};
