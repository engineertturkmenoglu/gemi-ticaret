<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The two qualifiers a dry-bulk desk writes after a term: on a sale or purchase the Incoterm variant (FOB stowed
 * and trimmed, CFR free out, liner out), and on a charter who loads and discharges the ship (liner, FI, FO, FIO,
 * FIOS, FIOST). Together with the Incoterms they decide who pays for loading and discharging.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contracts', function (Blueprint $table): void {
            $table->string('incoterm_variant', 20)->nullable()->after('inland_logistics');
            $table->string('cargo_handling', 10)->nullable()->after('incoterm_variant');
        });
    }

    public function down(): void
    {
        Schema::table('contracts', function (Blueprint $table): void {
            $table->dropColumn(['incoterm_variant', 'cargo_handling']);
        });
    }
};
