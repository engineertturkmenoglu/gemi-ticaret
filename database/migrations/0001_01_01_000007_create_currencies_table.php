<?php

declare(strict_types=1);

use Brick\Money\CurrencyType;
use Brick\Money\IsoCurrencyProvider;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Global ISO 4217 reference data. Names are localized at display time (symfony/intl); the table
 * holds identity, minor units and whether a currency may be selected for new records.
 */
return new class extends Migration
{
    /**
     * Precious metals, bond-market units, SDR, fund and testing codes. Real X-currencies such as
     * XAF, XOF, XCD and XPF stay active.
     */
    private const array NON_TRANSACTIONAL = ['XAG', 'XAU', 'XPD', 'XPT', 'XBA', 'XBB', 'XBC', 'XBD', 'XDR', 'XSU', 'XUA', 'XTS', 'XXX'];

    public function up(): void
    {
        Schema::create('currencies', function (Blueprint $table) {
            $table->char('code', 3)->primary();
            $table->unsignedSmallInteger('numeric_code')->nullable();
            $table->string('name', 100);
            $table->unsignedTinyInteger('minor_units');
            $table->boolean('is_active')->default(true);
        });

        $rows = [];
        foreach (IsoCurrencyProvider::getInstance()->getAvailableCurrencies() as $currency) {
            if ($currency->getCurrencyType() !== CurrencyType::IsoCurrent) {
                continue;
            }

            $rows[] = [
                'code' => $currency->getCurrencyCode(),
                'numeric_code' => $currency->getNumericCode(),
                'name' => $currency->getName(),
                'minor_units' => $currency->getDefaultFractionDigits(),
                'is_active' => ! in_array($currency->getCurrencyCode(), self::NON_TRANSACTIONAL, true),
            ];
        }

        foreach (array_chunk($rows, 100) as $chunk) {
            DB::table('currencies')->insert($chunk);
        }

        Schema::table('companies', function (Blueprint $table) {
            $table->foreign('reporting_currency')->references('code')->on('currencies')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropForeign(['reporting_currency']);
        });
        Schema::dropIfExists('currencies');
    }
};
