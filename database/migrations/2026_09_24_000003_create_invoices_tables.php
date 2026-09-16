<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('operation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contract_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('counterparty_id')->constrained()->restrictOnDelete();
            $table->string('direction', 12);
            $table->string('stage', 12);
            $table->string('status', 12);
            // Our own number for receivables, the counterparty's number for payables.
            $table->string('number', 60);
            $table->date('issue_date');
            $table->date('due_date')->nullable();
            $table->char('currency', 3);
            $table->decimal('subtotal', 20, 4)->default(0);
            $table->decimal('tax_amount', 20, 4)->nullable();
            $table->decimal('total', 20, 4)->default(0);
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete();
            $table->text('notes')->nullable();
            $table->text('status_reason')->nullable();
            $table->foreignId('status_changed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('status_changed_at')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->unique(['company_id', 'direction', 'counterparty_id', 'number'], 'invoices_number_unique');
            $table->index(['company_id', 'operation_id', 'direction', 'status'], 'invoices_operation_index');
            $table->foreign('currency')->references('code')->on('currencies')->restrictOnDelete();
        });

        Schema::create('invoice_lines', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(100);
            // Cost category for payables; for receivables it describes what is billed.
            $table->string('category', 30);
            $table->string('description', 200);
            $table->string('dimension', 10)->nullable();
            $table->decimal('quantity_base', 20, 3)->nullable();
            $table->string('unit', 16)->nullable();
            $table->decimal('unit_price', 20, 6)->nullable();
            $table->decimal('amount', 20, 4);
            $table->string('basis', 30)->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->index(['company_id', 'invoice_id', 'sort_order'], 'invoice_lines_order_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_lines');
        Schema::dropIfExists('invoices');
    }
};
