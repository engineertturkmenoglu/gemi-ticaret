<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reconciliation_runs', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('operation_id')->constrained()->restrictOnDelete();
            $table->string('strategy', 30);
            $table->string('engine_version', 40);
            $table->string('stage', 20);
            $table->char('input_hash', 64);
            $table->char('fingerprint', 64);
            $table->string('dimension', 10);
            $table->decimal('reference_base', 20, 3);
            $table->decimal('variance_base', 20, 3);
            $table->decimal('variance_pct', 12, 4);
            $table->boolean('within_tolerance')->nullable();
            $table->decimal('exposure_amount', 20, 4)->nullable();
            $table->char('exposure_currency', 3)->nullable();
            $table->string('confidence', 20);
            $table->json('result');
            $table->foreignId('run_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->index(['company_id', 'operation_id', 'created_at'], 'reconciliation_runs_company_operation_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reconciliation_runs');
    }
};
