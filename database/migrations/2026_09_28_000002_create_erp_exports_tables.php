<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('erp_exports', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->date('period_from');
            $table->date('period_to');
            $table->string('status', 20);
            $table->unsignedInteger('item_count')->default(0);
            // The payload's own digest, and the signature the receiving system checks it with.
            $table->char('checksum', 64);
            $table->char('signature', 64);
            $table->string('storage_path', 255);
            $table->unsignedBigInteger('size_bytes');
            $table->string('endpoint', 255)->nullable();
            $table->unsignedSmallInteger('delivery_attempts')->default(0);
            $table->dateTime('delivered_at')->nullable();
            $table->string('error_detail', 500)->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->index(['company_id', 'kind', 'created_at'], 'erp_exports_index');
        });

        Schema::create('erp_export_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('erp_export_id')->constrained('erp_exports')->cascadeOnDelete();
            $table->string('subject_type', 60);
            $table->unsignedBigInteger('subject_id');
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            // A record leaves for the ERP once; a retry re-sends the same export, it does not export it again.
            $table->unique(['company_id', 'subject_type', 'subject_id'], 'erp_export_items_unique');
            $table->index(['erp_export_id'], 'erp_export_items_export_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('erp_export_items');
        Schema::dropIfExists('erp_exports');
    }
};
