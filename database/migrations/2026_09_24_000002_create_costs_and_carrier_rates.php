<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('carrier_rates', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('carrier_id')->constrained('counterparties')->restrictOnDelete();
            $table->string('mode', 20);
            $table->foreignId('commodity_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('load_port_id')->nullable()->constrained('ports')->nullOnDelete();
            $table->foreignId('discharge_port_id')->nullable()->constrained('ports')->nullOnDelete();
            $table->string('destination', 150)->nullable();
            $table->string('basis', 20);
            $table->decimal('amount', 20, 4);
            $table->char('currency', 3);
            $table->decimal('minimum_charge', 20, 4)->nullable();
            $table->date('valid_from');
            $table->date('valid_to')->nullable();
            $table->string('notes', 255)->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->index(['company_id', 'carrier_id', 'mode', 'valid_from'], 'carrier_rates_lookup_index');
            $table->foreign('currency')->references('code')->on('currencies')->restrictOnDelete();
        });

        Schema::create('costs', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('operation_id')->constrained()->cascadeOnDelete();
            $table->string('category', 30);
            $table->string('status', 20);
            $table->string('source', 20);
            // What the figure was derived from (laytime calculation, case, carrier rate, invoice…).
            $table->string('source_type', 40)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->foreignId('counterparty_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('contract_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description', 200);
            $table->decimal('amount', 20, 4);
            $table->char('currency', 3);
            $table->string('dimension', 10)->nullable();
            $table->decimal('quantity_base', 20, 3)->nullable();
            $table->decimal('unit_rate', 20, 4)->nullable();
            $table->string('unit', 16)->nullable();
            $table->date('incurred_on');
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            // One derived line per source and category; manual lines are free-form.
            $table->unique(['company_id', 'operation_id', 'source_type', 'source_id', 'category'], 'costs_derived_unique');
            $table->index(['company_id', 'operation_id', 'category'], 'costs_operation_category_index');
            $table->foreign('currency')->references('code')->on('currencies')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('costs');
        Schema::dropIfExists('carrier_rates');
    }
};
