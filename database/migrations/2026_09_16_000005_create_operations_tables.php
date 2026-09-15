<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Gapless per-company counters for human references (e.g. OP-2026-0001).
        Schema::create('company_sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('sequence_key', 50);
            $table->unsignedBigInteger('next_value')->default(1);

            $table->unique(['company_id', 'sequence_key']);
        });

        Schema::create('operations', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('reference', 30);
            $table->string('title', 150)->nullable();
            $table->string('status', 20);
            $table->dateTime('status_changed_at');

            $table->foreignId('commodity_id')->constrained()->restrictOnDelete();
            $table->foreignId('vessel_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('load_port_id')->constrained('ports')->restrictOnDelete();
            $table->foreignId('discharge_port_id')->constrained('ports')->restrictOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained('counterparties')->restrictOnDelete();
            $table->foreignId('buyer_id')->nullable()->constrained('counterparties')->restrictOnDelete();
            $table->foreignId('agent_id')->nullable()->constrained('counterparties')->restrictOnDelete();

            // Bill of lading quantity: base unit for calculations + the value and unit as captured.
            $table->decimal('bl_quantity_base', 20, 3)->nullable();
            $table->decimal('bl_quantity_original', 20, 6)->nullable();
            $table->string('bl_quantity_unit', 16)->nullable();
            $table->date('bl_date')->nullable();

            $table->date('laycan_start')->nullable();
            $table->date('laycan_end')->nullable();
            // UTC instant; entered and shown in the discharge port time zone.
            $table->dateTime('eta_discharge')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->text('notes')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->unique(['company_id', 'reference']);
            $table->index(['company_id', 'status', 'eta_discharge']);
            $table->index(['company_id', 'vessel_id']);
        });

        Schema::create('operation_status_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('operation_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->text('reason')->nullable();
            $table->foreignId('changed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('changed_at', 6);

            $table->index(['company_id', 'operation_id', 'changed_at'], 'op_status_changes_company_op_changed_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operation_status_changes');
        Schema::dropIfExists('operations');
        Schema::dropIfExists('company_sequences');
    }
};
