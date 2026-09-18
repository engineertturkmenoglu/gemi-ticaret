<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sanctions_screenings', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('subject_type', 60);
            $table->unsignedBigInteger('subject_id');
            $table->string('screened_name', 200);
            $table->string('provider', 40);
            $table->string('list_version', 40);
            $table->string('outcome', 20);
            $table->unsignedInteger('match_count')->default(0);
            // What matched, kept with the screening so a decision can be reviewed against what was seen then.
            $table->json('matches')->nullable();
            // A person's decision about the matches, never the system's.
            $table->string('cleared_reason', 500)->nullable();
            $table->foreignId('cleared_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('cleared_at')->nullable();
            $table->foreignId('screened_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('screened_at');
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->index(['company_id', 'subject_type', 'subject_id', 'screened_at'], 'sanctions_subject_index');
            $table->index(['company_id', 'outcome'], 'sanctions_outcome_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sanctions_screenings');
    }
};
