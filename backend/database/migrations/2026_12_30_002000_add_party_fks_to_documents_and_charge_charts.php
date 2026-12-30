<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table): void {
            $table->foreign('party_id')
                ->references('id')
                ->on('parties')
                ->restrictOnDelete();
        });

        Schema::table('charge_charts', function (Blueprint $table): void {
            $table->foreign('party_id')
                ->references('id')
                ->on('parties')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('charge_charts', function (Blueprint $table): void {
            $table->dropForeign(['party_id']);
        });

        Schema::table('documents', function (Blueprint $table): void {
            $table->dropForeign(['party_id']);
        });
    }
};
