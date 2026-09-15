<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('photo_evidence', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('measurement_event_id')->constrained()->restrictOnDelete();
            $table->foreignId('document_id')->constrained()->restrictOnDelete();
            $table->char('sha256', 64);
            $table->string('status', 20);
            $table->json('flags');
            $table->dateTime('captured_at')->nullable();
            $table->boolean('capture_offset_known')->default(false);
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->decimal('reference_latitude', 9, 6)->nullable();
            $table->decimal('reference_longitude', 9, 6)->nullable();
            $table->string('reference_source', 20)->nullable();
            $table->unsignedInteger('distance_m')->nullable();
            $table->unsignedInteger('port_distance_m')->nullable();
            $table->integer('time_delta_seconds')->nullable();
            $table->string('camera_make', 100)->nullable();
            $table->string('camera_model', 100)->nullable();
            $table->string('software', 150)->nullable();
            $table->foreignId('uploaded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->unique(['measurement_event_id', 'document_id'], 'photo_evidence_measurement_document_unique');
            $table->index(['company_id', 'sha256'], 'photo_evidence_company_sha_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('photo_evidence');
    }
};
