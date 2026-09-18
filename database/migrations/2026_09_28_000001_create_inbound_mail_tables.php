<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            // The secret half of this company's inbound address. Rotatable, and unguessable on purpose.
            $table->char('inbound_token', 32)->nullable()->unique()->after('slug');
        });

        Schema::create('inbound_messages', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('provider_message_id', 190)->nullable();
            $table->string('from_address', 255);
            $table->string('from_name', 190)->nullable();
            $table->string('subject', 255)->nullable();
            $table->string('status', 20);
            // What the message named and what we matched it to, kept apart so a wrong match can be explained.
            $table->string('matched_reference', 60)->nullable();
            $table->foreignId('operation_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('attachment_count')->default(0);
            $table->string('note', 255)->nullable();
            $table->foreignId('handled_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('handled_at')->nullable();
            $table->dateTime('received_at');
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->index(['company_id', 'status', 'received_at'], 'inbound_messages_index');
            $table->unique(['company_id', 'provider_message_id'], 'inbound_messages_provider_unique');
        });

        Schema::create('inbound_attachments', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('inbound_message_id')->constrained('inbound_messages')->cascadeOnDelete();
            $table->string('filename', 255);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64);
            // Held apart from the document store until someone (or an unambiguous reference) files it.
            $table->string('storage_path', 255);
            $table->string('status', 20);
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete();
            $table->string('rejected_reason', 120)->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->index(['company_id', 'status'], 'inbound_attachments_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inbound_attachments');
        Schema::dropIfExists('inbound_messages');
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn('inbound_token'));
    }
};
