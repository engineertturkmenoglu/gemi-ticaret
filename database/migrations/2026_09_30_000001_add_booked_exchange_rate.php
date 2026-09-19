<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The rate a cost or an invoice was actually booked at, chosen by a person at the moment of the
 * transaction — the bank's rate of that day, the customs rate, the rate agreed in the contract.
 *
 * It is kept on the record rather than looked up later, because a table lookup answers "what was the
 * rate that day" and a booking answers "what did we actually convert this at". The quote currency is
 * stored with it: if the company's reporting currency ever changes, an old EUR→USD booking must not
 * be mistaken for EUR→TRY.
 */
return new class extends Migration
{
    /** @var list<string> */
    private array $tables = ['costs', 'invoices'];

    public function up(): void
    {
        foreach ($this->tables as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->decimal('exchange_rate', 20, 10)->nullable()->after('currency');
                $blueprint->string('exchange_rate_to', 3)->nullable()->after('exchange_rate');
                // manual = a person typed it; stored = taken from the exchange rate table when saved.
                $blueprint->string('exchange_rate_source', 20)->nullable()->after('exchange_rate_to');
            });
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->dropColumn(['exchange_rate', 'exchange_rate_to', 'exchange_rate_source']);
            });
        }
    }
};
