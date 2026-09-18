<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_calls', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            // Platform-wide work (a public rate bulletin) has no company.
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('integration', 40);
            $table->string('provider', 40);
            $table->string('operation', 40);
            $table->string('outcome', 20);
            $table->string('subject', 120)->nullable();
            $table->unsignedInteger('items')->default(0);
            $table->unsignedInteger('latency_ms')->default(0);
            $table->string('error_key', 60)->nullable();
            $table->string('error_detail', 500)->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->index(['integration', 'created_at'], 'integration_calls_index');
            $table->index(['company_id', 'created_at'], 'integration_calls_company_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_calls');
    }
};
