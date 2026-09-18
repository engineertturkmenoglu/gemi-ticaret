<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A claim letter draft belongs to a case, not just to its operation: two claims on one operation must not
     * share a draft.
     */
    public function up(): void
    {
        Schema::table('ai_interpretations', function (Blueprint $table): void {
            $table->foreignId('case_file_id')->nullable()->after('operation_id')->constrained('case_files')->cascadeOnDelete();
            $table->dropUnique('ai_interpretations_unique');
            $table->unique(['company_id', 'operation_id', 'case_file_id', 'purpose', 'fact_fingerprint', 'locale'], 'ai_interpretations_unique');
        });
    }

    public function down(): void
    {
        Schema::table('ai_interpretations', function (Blueprint $table): void {
            $table->dropUnique('ai_interpretations_unique');
            $table->dropConstrainedForeignId('case_file_id');
            $table->unique(['company_id', 'operation_id', 'purpose', 'fact_fingerprint', 'locale'], 'ai_interpretations_unique');
        });
    }
};
