<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('documentable_type', 50);
            $table->unsignedBigInteger('documentable_id');
            $table->string('document_type', 40);
            $table->string('title', 200);
            $table->string('original_filename', 255);
            // Random path on the private disk; never derived from user input.
            $table->string('storage_path', 255);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->foreignId('uploaded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            // Evidence is never destroyed silently: soft delete keeps the row and the file.
            $table->dateTime('deleted_at')->nullable();

            $table->index(['company_id', 'documentable_type', 'documentable_id'], 'documents_company_documentable_idx');
            $table->index(['company_id', 'sha256']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};
