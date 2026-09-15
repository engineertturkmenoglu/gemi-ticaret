<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tamper-evident, append-only audit log (ADR-010, docs/architecture.md §10).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_chain_heads', function (Blueprint $table) {
            $table->id();
            $table->string('chain_key', 64)->unique();
            $table->unsignedBigInteger('last_sequence')->default(0);
            $table->char('last_hash', 64);
            $table->dateTime('updated_at', 6)->nullable();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            // No cascading foreign keys: audit rows must never be updated or deleted as a side effect.
            $table->foreignId('company_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('chain_key', 64);
            $table->unsignedBigInteger('sequence');
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('actor_name')->nullable();
            $table->string('event', 100);
            $table->string('subject_type', 150)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->json('metadata')->nullable();
            $table->text('reason')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->dateTime('occurred_at', 6);
            $table->string('key_id', 16);
            $table->char('previous_hash', 64);
            $table->char('hash', 64);

            $table->unique(['chain_key', 'sequence']);
            $table->index(['company_id', 'occurred_at']);
            $table->index(['company_id', 'event']);
            $table->index(['subject_type', 'subject_id']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER audit_logs_block_update BEFORE UPDATE ON audit_logs
                FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs is append-only'
                SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER audit_logs_block_delete BEFORE DELETE ON audit_logs
                FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs is append-only'
                SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS audit_logs_block_update');
            DB::unprepared('DROP TRIGGER IF EXISTS audit_logs_block_delete');
        }

        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('audit_chain_heads');
    }
};
