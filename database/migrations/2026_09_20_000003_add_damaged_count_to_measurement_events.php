<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('measurement_events', function (Blueprint $table): void {
            // Units found damaged within a tally (they are included in quantity_base).
            $table->decimal('damaged_base', 20, 3)->nullable()->after('tare_base');
        });
    }

    public function down(): void
    {
        Schema::table('measurement_events', function (Blueprint $table): void {
            $table->dropColumn('damaged_base');
        });
    }
};
