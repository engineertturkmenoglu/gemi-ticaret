<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The same booking as costs and invoices, for the two other places money is decided: a claim, whose
 * amounts are agreed and recovered at a rate somebody accepted, and a laytime calculation, whose
 * demurrage is valued at a rate somebody chose when they closed it.
 */
return new class extends Migration
{
    /** @var array<string, string> table => the column the rate is written after */
    private array $tables = ['case_files' => 'currency', 'laytime_calculations' => 'currency'];

    public function up(): void
    {
        foreach ($this->tables as $table => $after) {
            Schema::table($table, function (Blueprint $blueprint) use ($after): void {
                $blueprint->decimal('exchange_rate', 20, 10)->nullable()->after($after);
                $blueprint->string('exchange_rate_to', 3)->nullable()->after('exchange_rate');
                $blueprint->string('exchange_rate_source', 20)->nullable()->after('exchange_rate_to');
            });
        }
    }

    public function down(): void
    {
        foreach (array_keys($this->tables) as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->dropColumn(['exchange_rate', 'exchange_rate_to', 'exchange_rate_source']);
            });
        }
    }
};
