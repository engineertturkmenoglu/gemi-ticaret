<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transport_assets', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            // NULL carrier = own fleet.
            $table->foreignId('carrier_id')->nullable()->constrained('counterparties')->restrictOnDelete();
            $table->string('kind', 20);
            // Normalized for matching (e.g. "31ABC123"); display keeps what people wrote.
            $table->string('identifier', 30);
            $table->string('display_identifier', 40);
            $table->decimal('capacity_kg', 20, 3)->nullable();
            $table->decimal('tare_kg', 20, 3)->nullable();
            $table->text('notes')->nullable();
            $table->dateTime('archived_at')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->unique(['company_id', 'kind', 'identifier']);
            $table->index(['company_id', 'carrier_id']);
        });

        Schema::create('drivers', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('carrier_id')->nullable()->constrained('counterparties')->restrictOnDelete();
            // Personal data (KVKK/GDPR): audited without values, erasable by anonymization.
            $table->string('full_name', 150);
            $table->string('phone', 50)->nullable();
            $table->string('license_number', 50)->nullable();
            // The national ID itself is never stored: a keyed hash for duplicate detection + last 4 digits.
            $table->char('national_id_hash', 64)->nullable();
            $table->char('national_id_last4', 4)->nullable();
            $table->dateTime('anonymized_at')->nullable();
            $table->dateTime('archived_at')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->unique(['company_id', 'national_id_hash']);
            $table->index(['company_id', 'carrier_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('drivers');
        Schema::dropIfExists('transport_assets');
    }
};
