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
            // Vessel-level figures (BL, draft surveys, ship's figures) belong to a port side, not a leg.
            $table->string('port_side', 10)->nullable()->after('transport_leg_id');
            $table->foreignId('surveyor_id')->nullable()->after('source_document_id')->constrained('counterparties')->nullOnDelete();
            $table->text('notes')->nullable()->after('longitude');
        });
    }

    public function down(): void
    {
        Schema::table('measurement_events', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('surveyor_id');
            $table->dropColumn(['port_side', 'notes']);
        });
    }
};
