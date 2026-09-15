<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            // Tenant of the notification (users can belong to several companies); inbox views filter on it.
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete();
            $table->text('data');
            $table->dateTime('read_at')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->index(['company_id', 'notifiable_type', 'notifiable_id', 'read_at'], 'notifications_company_inbox_index');
        });

        Schema::create('claim_time_bar_alerts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('case_file_id')->constrained()->cascadeOnDelete();
            // Days before the time bar the alert was for; -1 = time bar missed.
            $table->smallInteger('threshold_days');
            $table->date('time_bar_on');
            $table->unsignedSmallInteger('recipients');
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->unique(['company_id', 'case_file_id', 'threshold_days', 'time_bar_on'], 'claim_time_bar_alerts_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('claim_time_bar_alerts');
        Schema::dropIfExists('notifications');
    }
};
