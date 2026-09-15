<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ports', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            // NULL = global reference port; otherwise a port/terminal/jetty defined by one company.
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete();
            $table->char('unlocode', 5)->nullable();
            $table->string('name', 150);
            $table->char('country_code', 2);
            // IANA identifier; operational events at this port are displayed in this zone.
            $table->string('timezone', 64);
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->boolean('is_active')->default(true);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->unique(['company_id', 'unlocode']);
            $table->index(['company_id', 'name']);
            $table->index(['country_code', 'name']);
        });

        Schema::create('vessels', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->char('imo_number', 7)->nullable();
            $table->string('name', 150);
            $table->string('vessel_type', 30);
            $table->char('flag_country_code', 2)->nullable();
            $table->char('mmsi', 9)->nullable();
            $table->string('call_sign', 20)->nullable();
            $table->unsignedSmallInteger('year_built')->nullable();
            // Mass in base unit kilograms (ADR-011); displayed in the company mass unit.
            $table->decimal('deadweight_kg', 20, 3)->nullable();
            // Gross tonnage is a dimensionless capacity index, not a mass.
            $table->unsignedInteger('gross_tonnage')->nullable();
            $table->text('notes')->nullable();
            // Where particulars came from when enriched by an external provider.
            $table->string('particulars_source', 50)->nullable();
            $table->dateTime('particulars_fetched_at')->nullable();
            $table->dateTime('archived_at')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->unique(['company_id', 'imo_number']);
            $table->index(['company_id', 'archived_at', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vessels');
        Schema::dropIfExists('ports');
    }
};
