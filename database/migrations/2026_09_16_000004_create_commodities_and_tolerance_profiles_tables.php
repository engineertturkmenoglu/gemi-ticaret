<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commodities', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            // NULL = global template; otherwise defined by one company (SharedOrTenantOwned).
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('hs_code', 12)->nullable();
            $table->string('cargo_type', 20);
            $table->string('primary_measure', 20);
            $table->json('secondary_measures');
            $table->boolean('quality_tracked')->default(false);
            $table->boolean('moisture_governed')->default(false);
            // Unit people enter and read quantities in; storage is always the dimension base unit.
            $table->string('default_unit', 16);
            $table->text('notes')->nullable();
            $table->dateTime('archived_at')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->unique(['company_id', 'name']);
            $table->index(['company_id', 'cargo_type']);
        });

        Schema::create('tolerance_profiles', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            // Each NULL means "any": the most specific matching profile wins.
            $table->foreignId('commodity_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('load_port_id')->nullable()->constrained('ports')->nullOnDelete();
            $table->foreignId('discharge_port_id')->nullable()->constrained('ports')->nullOnDelete();
            $table->string('scope', 20);
            // Percentages of the reference quantity, e.g. 0.2500 = 0.25 %.
            $table->decimal('expected_loss_pct', 7, 4)->default(0);
            $table->decimal('tolerance_pct', 7, 4);
            // "…or this quantity, whichever is greater", in the commodity's base unit.
            $table->decimal('minimum_tolerance_base', 20, 3)->nullable();
            $table->text('notes')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->index(['company_id', 'commodity_id', 'scope']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tolerance_profiles');
        Schema::dropIfExists('commodities');
    }
};
