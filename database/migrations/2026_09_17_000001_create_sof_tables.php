<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sof_event_types', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            // NULL = system type (translated, may carry a laytime milestone); otherwise company-defined.
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('code', 60);
            $table->string('name', 120)->nullable();
            $table->string('category', 30);
            $table->string('milestone', 30)->nullable();
            // Period types have a start and an end (e.g. rain stoppage); others are instants.
            $table->boolean('is_period')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(100);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->unique(['company_id', 'code']);
        });

        Schema::create('sof_events', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('operation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sof_event_type_id')->constrained()->restrictOnDelete();
            $table->string('port_side', 10);
            // UTC instants, entered and displayed in the time zone of the port on that side.
            $table->dateTime('occurred_at');
            $table->dateTime('ended_at')->nullable();
            $table->string('confidence', 20);
            $table->foreignId('source_document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->text('remarks')->nullable();
            $table->foreignId('recorded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->text('deletion_reason')->nullable();

            $table->index(['company_id', 'operation_id', 'port_side', 'occurred_at'], 'sof_events_company_op_side_time_idx');
        });

        // Every correction is kept and shown next to the event (never hidden).
        Schema::create('sof_event_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sof_event_id')->constrained()->cascadeOnDelete();
            $table->json('old_values');
            $table->json('new_values');
            $table->text('reason');
            $table->foreignId('changed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('changed_at', 6);

            $table->index(['company_id', 'sof_event_id', 'changed_at'], 'sof_event_revisions_company_event_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sof_event_revisions');
        Schema::dropIfExists('sof_events');
        Schema::dropIfExists('sof_event_types');
    }
};
