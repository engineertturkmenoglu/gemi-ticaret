<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exchange_rates', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            // NULL = platform rate available to every company; otherwise the company's own rate.
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete();
            $table->char('base_currency', 3);
            $table->char('quote_currency', 3);
            // 1 base = rate quote, at ten decimals.
            $table->decimal('rate', 20, 10);
            $table->date('rate_date');
            $table->string('source', 60);
            $table->string('notes', 255)->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->unique(['company_id', 'base_currency', 'quote_currency', 'rate_date', 'source'], 'exchange_rates_unique');
            $table->index(['company_id', 'base_currency', 'quote_currency', 'rate_date'], 'exchange_rates_lookup_index');
            $table->foreign('base_currency')->references('code')->on('currencies')->restrictOnDelete();
            $table->foreign('quote_currency')->references('code')->on('currencies')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exchange_rates');
    }
};
