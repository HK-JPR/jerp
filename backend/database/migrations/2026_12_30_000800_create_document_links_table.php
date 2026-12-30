<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('document_links', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('from_document_id')->constrained('documents')->restrictOnDelete();
            $table->foreignId('to_document_id')->constrained('documents')->restrictOnDelete();
            $table->string('relation', 40);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(
                ['from_document_id', 'to_document_id', 'relation'],
                'document_links_from_to_relation_unique',
            );
            $table->index(['to_document_id', 'relation'], 'document_links_to_relation_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_links');
    }
};
