<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * One operation can discharge several vessels (a cargo split over three ships is one sale, one
 * buyer, one discharge port). Each vessel on an operation is a parcel: her own bill of lading and
 * draft survey, her own trucks, and therefore her own ship → truck → destination chain.
 *
 * operations.vessel_id stays as the lead vessel — derived from the parcels, never the other way
 * round — so the single-vessel screens, laytime and the port call keep working untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('operation_vessels', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('operation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vessel_id')->constrained()->restrictOnDelete();
            // Order of arrival at the discharge port; 1 is the lead vessel of the operation.
            $table->unsignedInteger('sequence');
            $table->text('notes')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            // A vessel appears once per operation, and the order is unambiguous.
            $table->unique(['operation_id', 'vessel_id']);
            $table->unique(['operation_id', 'sequence']);
            $table->index(['company_id', 'vessel_id']);
        });

        Schema::table('transport_legs', function (Blueprint $table) {
            // Which vessel this truck was loaded from. Null only while an operation has no vessel.
            $table->foreignId('operation_vessel_id')->nullable()->after('operation_id')
                ->constrained()->restrictOnDelete();
            $table->index(['company_id', 'operation_vessel_id'], 'legs_company_operation_vessel_idx');
        });

        Schema::table('measurement_events', function (Blueprint $table) {
            // Vessel-level figures (bill of lading, draft survey) belong to one parcel.
            $table->foreignId('operation_vessel_id')->nullable()->after('operation_id')
                ->constrained()->restrictOnDelete();
        });

        $this->backfill();
    }

    /**
     * Every operation that already names a vessel gets her as parcel 1, and her existing trips and
     * vessel figures are stamped with it — the data says the same thing afterwards as before.
     */
    private function backfill(): void
    {
        DB::table('operations')->whereNotNull('vessel_id')->orderBy('id')
            ->select(['id', 'company_id', 'vessel_id', 'created_at'])
            ->chunkById(500, function ($operations): void {
                foreach ($operations as $operation) {
                    $parcelId = DB::table('operation_vessels')->insertGetId([
                        'ulid' => (string) Str::ulid(),
                        'company_id' => $operation->company_id,
                        'operation_id' => $operation->id,
                        'vessel_id' => $operation->vessel_id,
                        'sequence' => 1,
                        'created_at' => $operation->created_at,
                        'updated_at' => $operation->created_at,
                    ]);

                    DB::table('transport_legs')->where('operation_id', $operation->id)
                        ->update(['operation_vessel_id' => $parcelId]);
                    DB::table('measurement_events')->where('operation_id', $operation->id)
                        ->whereNull('transport_leg_id')->update(['operation_vessel_id' => $parcelId]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('measurement_events', function (Blueprint $table) {
            $table->dropForeign(['operation_vessel_id']);
            $table->dropColumn('operation_vessel_id');
        });

        Schema::table('transport_legs', function (Blueprint $table) {
            $table->dropForeign(['operation_vessel_id']);
            $table->dropIndex('legs_company_operation_vessel_idx');
            $table->dropColumn('operation_vessel_id');
        });

        Schema::dropIfExists('operation_vessels');
    }
};
