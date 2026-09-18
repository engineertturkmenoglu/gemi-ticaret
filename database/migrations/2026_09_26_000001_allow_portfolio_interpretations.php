<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An executive reading is about the whole portfolio, so it belongs to no single operation.
     */
    public function up(): void
    {
        Schema::table('ai_interpretations', function (Blueprint $table): void {
            $table->dropForeign(['operation_id']);
            $table->unsignedBigInteger('operation_id')->nullable()->change();
            $table->foreign('operation_id')->references('id')->on('operations')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ai_interpretations', function (Blueprint $table): void {
            $table->dropForeign(['operation_id']);
            $table->unsignedBigInteger('operation_id')->nullable(false)->change();
            $table->foreign('operation_id')->references('id')->on('operations')->cascadeOnDelete();
        });
    }
};
