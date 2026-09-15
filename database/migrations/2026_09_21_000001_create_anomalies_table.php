<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anomalies', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('operation_id')->constrained()->restrictOnDelete();
            $table->string('rule', 40);
            $table->string('subject_type', 40);
            $table->unsignedBigInteger('subject_id');
            // One anomaly per rule and subject; re-detection updates it instead of duplicating.
            $table->char('dedupe_key', 64);
            $table->string('severity', 10);
            $table->string('status', 15);
            $table->json('context');
            $table->string('dimension', 10)->nullable();
            $table->decimal('quantity_base', 20, 3)->nullable();
            $table->dateTime('first_detected_at');
            $table->dateTime('last_detected_at');
            $table->dateTime('resolved_at')->nullable();
            $table->text('status_reason')->nullable();
            $table->foreignId('status_changed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('status_changed_at')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->unique(['company_id', 'dedupe_key'], 'anomalies_company_dedupe_unique');
            $table->index(['company_id', 'operation_id', 'status', 'severity'], 'anomalies_company_operation_status_index');
            $table->index(['company_id', 'status', 'severity'], 'anomalies_company_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anomalies');
    }
};
