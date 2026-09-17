<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_interpretations', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('operation_id')->constrained()->cascadeOnDelete();
            $table->string('purpose', 40);
            // The facts the answer was written from: the same facts always reuse the same answer.
            $table->char('fact_fingerprint', 64);
            $table->string('locale', 10);
            $table->string('prompt_version', 20);
            $table->text('facts');
            $table->text('body');
            $table->string('cited', 500)->nullable();
            $table->foreignId('ai_interaction_id')->nullable()->constrained('ai_interactions')->nullOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->unique(['company_id', 'operation_id', 'purpose', 'fact_fingerprint', 'locale'], 'ai_interpretations_unique');
            $table->index(['company_id', 'operation_id', 'purpose'], 'ai_interpretations_lookup_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_interpretations');
    }
};
