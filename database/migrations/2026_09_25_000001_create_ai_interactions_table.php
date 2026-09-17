<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_interactions', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('purpose', 40);
            $table->string('status', 20);
            $table->string('provider', 30);
            $table->string('model', 80);
            $table->string('prompt_version', 20);
            $table->string('locale', 10)->nullable();
            $table->string('subject_type', 60)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            // Metering, not a ledger amount: six decimals because a single call can cost a fraction of a cent.
            $table->decimal('cost_usd', 20, 6)->default(0);
            $table->unsignedInteger('latency_ms')->default(0);
            $table->string('error_key', 60)->nullable();
            $table->string('error_detail', 500)->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->index(['company_id', 'created_at'], 'ai_interactions_company_index');
            $table->index(['company_id', 'purpose', 'created_at'], 'ai_interactions_purpose_index');
            $table->index(['subject_type', 'subject_id'], 'ai_interactions_subject_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_interactions');
    }
};
