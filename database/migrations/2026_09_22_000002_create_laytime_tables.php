<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('laytime_overrides', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('operation_id')->constrained()->restrictOnDelete();
            $table->string('port_side', 10);
            $table->string('field', 30);
            $table->foreignId('sof_event_id')->nullable()->constrained()->nullOnDelete();
            $table->json('old_value')->nullable();
            $table->json('new_value');
            $table->text('reason');
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('revoked_at')->nullable();
            $table->foreignId('revoked_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('revoke_reason')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->index(['company_id', 'operation_id', 'port_side', 'revoked_at'], 'laytime_overrides_active_index');
        });

        Schema::create('laytime_calculations', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('operation_id')->constrained()->restrictOnDelete();
            $table->string('port_side', 10);
            $table->foreignId('contract_id')->nullable()->constrained()->nullOnDelete();
            $table->string('engine_version', 20);
            $table->string('stage', 20);
            $table->char('input_hash', 64);
            $table->char('fingerprint', 64);
            $table->dateTime('laytime_commenced_at');
            $table->dateTime('ended_at');
            $table->dateTime('laytime_expired_at')->nullable();
            $table->unsignedInteger('allowed_minutes');
            $table->unsignedInteger('used_minutes');
            $table->unsignedInteger('remaining_minutes');
            $table->unsignedInteger('demurrage_minutes');
            $table->unsignedInteger('despatch_minutes');
            $table->decimal('demurrage_amount', 20, 4)->nullable();
            $table->decimal('despatch_amount', 20, 4)->nullable();
            $table->char('currency', 3)->nullable();
            $table->string('confidence', 20);
            $table->json('inputs');
            $table->json('result');
            $table->foreignId('calculated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->index(['company_id', 'operation_id', 'port_side', 'created_at'], 'laytime_calculations_operation_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('laytime_calculations');
        Schema::dropIfExists('laytime_overrides');
    }
};
