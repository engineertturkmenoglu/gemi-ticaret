<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Structured contract terms, kept separate from the signed original (attached as a document).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contracts', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('contract_type', 30);
            $table->string('reference', 60);
            $table->string('status', 20);
            $table->foreignId('counterparty_id')->constrained()->restrictOnDelete();
            $table->foreignId('commodity_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('contract_date')->nullable();
            $table->string('incoterm', 3)->nullable();
            $table->foreignId('load_port_id')->nullable()->constrained('ports')->restrictOnDelete();
            $table->foreignId('discharge_port_id')->nullable()->constrained('ports')->restrictOnDelete();
            $table->date('laycan_start')->nullable();
            $table->date('laycan_end')->nullable();

            // Quantity: base unit + as captured; ± tolerance (more-or-less option).
            $table->decimal('quantity_base', 20, 3)->nullable();
            $table->decimal('quantity_original', 20, 6)->nullable();
            $table->string('quantity_unit', 16)->nullable();
            $table->decimal('quantity_tolerance_pct', 7, 4)->nullable();

            // Price: fixed unit price in the original currency, or an index-linked formula.
            $table->string('price_basis', 20)->nullable();
            $table->decimal('unit_price', 20, 4)->nullable();
            $table->char('price_currency', 3)->nullable();
            $table->string('price_unit', 16)->nullable();
            $table->text('price_formula')->nullable();

            // Laytime & demurrage terms (inputs of the Phase 5 engine).
            $table->decimal('discharge_rate_base', 20, 3)->nullable();
            $table->string('discharge_rate_unit', 16)->nullable();
            $table->string('laytime_basis', 20)->nullable();
            $table->unsignedSmallInteger('notice_time_hours')->nullable();
            $table->decimal('demurrage_rate_per_day', 20, 4)->nullable();
            $table->decimal('despatch_rate_per_day', 20, 4)->nullable();
            $table->char('demurrage_currency', 3)->nullable();
            // Days after completion within which a demurrage claim with documents must be submitted.
            $table->unsignedSmallInteger('claim_time_bar_days')->nullable();

            $table->text('notes')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->unique(['company_id', 'contract_type', 'reference']);
            $table->index(['company_id', 'status']);
            $table->index(['company_id', 'counterparty_id']);
            $table->foreign('price_currency')->references('code')->on('currencies')->restrictOnDelete();
            $table->foreign('demurrage_currency')->references('code')->on('currencies')->restrictOnDelete();
        });

        Schema::create('contract_operation', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contract_id')->constrained()->cascadeOnDelete();
            $table->foreignId('operation_id')->constrained()->cascadeOnDelete();
            $table->dateTime('created_at')->nullable();

            $table->unique(['contract_id', 'operation_id']);
            $table->index(['company_id', 'operation_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contract_operation');
        Schema::dropIfExists('contracts');
    }
};
