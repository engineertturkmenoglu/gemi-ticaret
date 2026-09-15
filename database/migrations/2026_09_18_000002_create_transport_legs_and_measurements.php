<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transport_legs', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('operation_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('sequence');
            $table->string('mode', 20);
            $table->string('status', 20);
            $table->foreignId('carrier_id')->nullable()->constrained('counterparties')->restrictOnDelete();
            $table->foreignId('asset_id')->nullable()->constrained('transport_assets')->restrictOnDelete();
            $table->foreignId('trailer_asset_id')->nullable()->constrained('transport_assets')->restrictOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained('drivers')->restrictOnDelete();
            // As captured in the field, even when the vehicle is not (yet) in the fleet register.
            $table->string('vehicle_identifier', 30)->nullable();
            $table->string('vehicle_display', 40)->nullable();
            $table->string('trailer_identifier', 30)->nullable();
            $table->string('waybill_number', 60)->nullable();
            $table->string('destination', 150)->nullable();
            $table->json('seal_numbers')->nullable();
            $table->dateTime('departed_at')->nullable();
            $table->dateTime('arrived_at')->nullable();
            $table->text('notes')->nullable();
            $table->text('cancellation_reason')->nullable();
            // Idempotency key of offline captures (slice 3.3).
            $table->uuid('client_uuid')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->unique(['operation_id', 'sequence']);
            $table->unique(['company_id', 'client_uuid']);
            $table->index(['company_id', 'operation_id', 'status']);
            $table->index(['company_id', 'vehicle_identifier']);
        });

        Schema::create('measurement_events', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('operation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('transport_leg_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('point', 30);
            $table->string('method', 30);
            $table->string('dimension', 10);
            // Net quantity in the dimension base unit (kg / L / piece) — what reconciliation uses.
            $table->decimal('quantity_base', 20, 3);
            // Weighbridge detail, base unit.
            $table->decimal('gross_base', 20, 3)->nullable();
            $table->decimal('tare_base', 20, 3)->nullable();
            // As captured (evidence).
            $table->decimal('original_value', 20, 6);
            $table->string('original_unit', 16);
            $table->decimal('moisture_pct', 7, 4)->nullable();
            $table->string('confidence', 20);
            $table->dateTime('measured_at');
            $table->string('ticket_number', 60)->nullable();
            $table->foreignId('source_document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->foreignId('recorded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            // Corrections never overwrite: a new measurement supersedes the old one with a reason.
            $table->foreignId('superseded_by_id')->nullable()->constrained('measurement_events')->nullOnDelete();
            $table->dateTime('superseded_at')->nullable();
            $table->text('supersede_reason')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->index(['company_id', 'operation_id', 'point', 'superseded_at'], 'measurements_company_op_point_idx');
            $table->index(['company_id', 'transport_leg_id']);
            $table->index(['company_id', 'ticket_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('measurement_events');
        Schema::dropIfExists('transport_legs');
    }
};
