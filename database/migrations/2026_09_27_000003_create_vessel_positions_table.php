<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vessel_positions', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vessel_id')->constrained()->cascadeOnDelete();
            // Third-party navigational data. Stored as DECIMAL like every other number in this database — no
            // column here is binary floating point, whatever the figure is for (ADR-060).
            $table->decimal('latitude', 9, 6);
            $table->decimal('longitude', 9, 6);
            $table->decimal('speed_knots', 5, 1)->nullable();
            $table->decimal('course_degrees', 4, 1)->nullable();
            $table->string('destination', 120)->nullable();
            $table->string('navigational_status', 120)->nullable();
            $table->dateTime('eta')->nullable();
            // When the provider saw it, not when we asked: a position is only as good as its age.
            $table->dateTime('reported_at');
            $table->dateTime('fetched_at');
            $table->string('provider', 40);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->index(['company_id', 'vessel_id', 'reported_at'], 'vessel_positions_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vessel_positions');
    }
};
