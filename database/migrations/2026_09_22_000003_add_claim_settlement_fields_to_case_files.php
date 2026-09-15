<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('case_files', function (Blueprint $table): void {
            // receivable: we claim money; payable: a claim against us (e.g. owners' demurrage).
            $table->string('direction', 12)->default('receivable')->after('type');
            $table->decimal('amount_agreed', 20, 4)->nullable()->after('amount_claimed');
            $table->date('agreed_on')->nullable()->after('amount_agreed');
            $table->foreignId('laytime_calculation_id')->nullable()->after('operation_id')->constrained()->nullOnDelete();
            $table->foreignId('contract_id')->nullable()->after('laytime_calculation_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('case_files', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('contract_id');
            $table->dropConstrainedForeignId('laytime_calculation_id');
            $table->dropColumn(['direction', 'amount_agreed', 'agreed_on']);
        });
    }
};
