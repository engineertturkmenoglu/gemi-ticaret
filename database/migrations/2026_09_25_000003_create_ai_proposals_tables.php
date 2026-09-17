<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_proposals', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('purpose', 40);
            $table->string('status', 20);
            // What the proposal is about (a contract, an operation's SOF …) and where it was read from.
            $table->string('subject_type', 60);
            $table->unsignedBigInteger('subject_id');
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source_name', 255)->nullable();
            $table->string('prompt_version', 20);
            $table->foreignId('ai_interaction_id')->nullable()->constrained('ai_interactions')->nullOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('applied_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('applied_at')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->index(['company_id', 'subject_type', 'subject_id', 'status'], 'ai_proposals_subject_index');
        });

        Schema::create('ai_proposal_fields', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ai_proposal_id')->constrained('ai_proposals')->cascadeOnDelete();
            $table->string('path', 60);
            $table->string('status', 20);
            // What the model read, what it quoted as evidence, and what the record said at the time.
            $table->string('proposed_value', 255)->nullable();
            $table->string('quote', 1000)->nullable();
            $table->string('current_value', 255)->nullable();
            // What the person actually confirmed — the same value, an edit, or nothing.
            $table->string('accepted_value', 255)->nullable();
            $table->string('rejection_reason', 255)->nullable();
            $table->foreignId('decided_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->unique(['ai_proposal_id', 'path'], 'ai_proposal_fields_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_proposal_fields');
        Schema::dropIfExists('ai_proposals');
    }
};
