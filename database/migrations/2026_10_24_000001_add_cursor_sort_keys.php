<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cursor pagination walks a list by comparing the last row's sort values, so every sort key must be a
 * plain, never-null column. Four lists sorted on an expression or on a column that may be empty get a
 * stored generated key that keeps their order exactly as it was:
 *
 * - operations: soonest ETA first, operations without an ETA last;
 * - contracts: newest contract date first, undated contracts last;
 * - anomalies: critical → high → medium → low;
 * - drivers: active drivers first, anonymised ones after them.
 *
 * Each key is indexed with the tenant and the unique tie-breaker the lists page by.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operations', function (Blueprint $table): void {
            $table->dateTime('eta_sort')->storedAs("coalesce(`eta_discharge`, '9999-12-31 23:59:59')")->after('eta_discharge');
            $table->index(['company_id', 'eta_sort', 'id'], 'operations_cursor_index');
        });

        Schema::table('contracts', function (Blueprint $table): void {
            $table->date('contract_date_sort')->storedAs("coalesce(`contract_date`, '1000-01-01')")->after('contract_date');
            $table->index(['company_id', 'contract_date_sort', 'id'], 'contracts_cursor_index');
        });

        Schema::table('anomalies', function (Blueprint $table): void {
            $table->unsignedTinyInteger('severity_rank')->storedAs("field(`severity`, 'critical', 'high', 'medium', 'low')")->after('severity');
            $table->index(['company_id', 'severity_rank', 'last_detected_at', 'id'], 'anomalies_cursor_index');
        });

        Schema::table('drivers', function (Blueprint $table): void {
            $table->boolean('is_anonymized')->storedAs('`anonymized_at` is not null')->after('anonymized_at');
            $table->index(['company_id', 'is_anonymized', 'full_name', 'id'], 'drivers_cursor_index');
        });
    }

    public function down(): void
    {
        Schema::table('drivers', function (Blueprint $table): void {
            $table->dropIndex('drivers_cursor_index');
            $table->dropColumn('is_anonymized');
        });

        Schema::table('anomalies', function (Blueprint $table): void {
            $table->dropIndex('anomalies_cursor_index');
            $table->dropColumn('severity_rank');
        });

        Schema::table('contracts', function (Blueprint $table): void {
            $table->dropIndex('contracts_cursor_index');
            $table->dropColumn('contract_date_sort');
        });

        Schema::table('operations', function (Blueprint $table): void {
            $table->dropIndex('operations_cursor_index');
            $table->dropColumn('eta_sort');
        });
    }
};
