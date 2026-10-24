<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who moves the cargo once it is off the ship. Under a sale delivered at the port (FOB, CFR, CIF…) the buyer
 * collects it with their own trucks and our trips stop at the ship's rail; under a sale delivered at the buyer's
 * site (DAP, DDP…) the trucking is ours. A contract may state it outright; when it does not, its Incoterm decides.
 *
 * Without our own trucks there is no port weighbridge of ours to count the discharge by, so the port's own daily
 * discharge reports — the agent's, the stevedore's, the surveyor's, the terminal's or the master's cumulative
 * tonnage — become the evidence of how far the discharge has come.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contracts', function (Blueprint $table): void {
            // ours | buyer; null = follow the Incoterm.
            $table->string('inland_logistics', 10)->nullable()->after('incoterm');
        });

        Schema::create('discharge_reports', function (Blueprint $table): void {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('operation_id')->constrained()->cascadeOnDelete();
            // The ship this tonnage came off, once an operation carries several.
            $table->foreignId('operation_vessel_id')->nullable()->constrained()->restrictOnDelete();
            $table->dateTime('reported_at');
            // Cumulative quantity discharged up to reported_at, in base units of its dimension.
            $table->string('dimension', 10);
            $table->decimal('cumulative_base', 24, 3);
            $table->string('original_value', 40);
            $table->string('original_unit', 10);
            $table->string('source', 20);
            $table->string('confidence', 20);
            $table->foreignId('source_document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->text('remarks')->nullable();
            $table->foreignId('recorded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('voided_at')->nullable();
            $table->text('void_reason')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->index(['company_id', 'operation_id', 'reported_at'], 'discharge_reports_timeline_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discharge_reports');
        Schema::table('contracts', function (Blueprint $table): void {
            $table->dropColumn('inland_logistics');
        });
    }
};
