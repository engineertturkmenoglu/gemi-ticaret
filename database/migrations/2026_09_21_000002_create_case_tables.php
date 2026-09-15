<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('case_files', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('operation_id')->constrained()->restrictOnDelete();
            $table->string('reference', 20);
            $table->string('type', 30);
            $table->string('status', 20);
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->foreignId('counterparty_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->char('currency', 3);
            $table->decimal('amount_detected', 20, 4)->nullable();
            $table->decimal('amount_claimed', 20, 4)->nullable();
            // Sum of recorded recoveries; never typed in directly.
            $table->decimal('amount_recovered', 20, 4)->default(0);
            $table->string('dimension', 10)->nullable();
            $table->decimal('quantity_base', 20, 3)->nullable();
            $table->date('time_bar_on')->nullable();
            $table->dateTime('submitted_at')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->unique(['company_id', 'reference'], 'case_files_company_reference_unique');
            $table->index(['company_id', 'status', 'type'], 'case_files_company_status_index');
            $table->index(['company_id', 'operation_id'], 'case_files_company_operation_index');
        });

        Schema::create('case_evidence', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('case_file_id')->constrained()->cascadeOnDelete();
            $table->string('evidence_type', 40);
            $table->unsignedBigInteger('evidence_id');
            $table->string('note', 500)->nullable();
            $table->foreignId('added_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->unique(['case_file_id', 'evidence_type', 'evidence_id'], 'case_evidence_unique');
            $table->index(['company_id', 'evidence_type', 'evidence_id'], 'case_evidence_company_subject_index');
        });

        Schema::create('case_notes', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('case_file_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->text('body')->nullable();
            $table->string('direction', 10)->nullable();
            $table->decimal('amount', 20, 4)->nullable();
            $table->char('currency', 3)->nullable();
            $table->string('external_reference', 100)->nullable();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->date('occurred_on');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->index(['company_id', 'case_file_id', 'occurred_on'], 'case_notes_company_case_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('case_notes');
        Schema::dropIfExists('case_evidence');
        Schema::dropIfExists('case_files');
    }
};
