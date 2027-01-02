<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('document_lines', static function (Blueprint $table): void {
            $table->foreign('tag_id', 'document_lines_tag_id_foreign')
                ->references('id')
                ->on('tags')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('document_lines', static function (Blueprint $table): void {
            $table->dropForeign('document_lines_tag_id_foreign');
        });
    }
};
