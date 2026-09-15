<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** System event types whose time does not count as laytime by default (overridable per calculation). */
    private const array EXCLUDED_SYSTEM_TYPES = ['weather_stoppage', 'equipment_breakdown', 'shifting', 'shore_holiday', 'initial_draft_survey', 'final_draft_survey'];

    public function up(): void
    {
        Schema::table('sof_event_types', function (Blueprint $table): void {
            $table->string('laytime_effect', 10)->default('counts')->after('is_period');
        });
        DB::table('sof_event_types')->whereNull('company_id')->whereIn('code', self::EXCLUDED_SYSTEM_TYPES)->update(['laytime_effect' => 'excluded']);

        Schema::table('contracts', function (Blueprint $table): void {
            // Fixed laytime allowance; when empty, laytime = cargo quantity ÷ discharge rate per day.
            $table->decimal('laytime_allowed_hours', 8, 2)->nullable()->after('notice_time_hours');
        });
    }

    public function down(): void
    {
        Schema::table('contracts', function (Blueprint $table): void {
            $table->dropColumn('laytime_allowed_hours');
        });
        Schema::table('sof_event_types', function (Blueprint $table): void {
            $table->dropColumn('laytime_effect');
        });
    }
};
