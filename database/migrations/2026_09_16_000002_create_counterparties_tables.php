<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('counterparties', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('legal_name', 255)->nullable();
            $table->char('country_code', 2)->nullable();
            $table->string('tax_number', 50)->nullable();
            $table->string('registration_number', 50)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('website')->nullable();
            $table->text('address')->nullable();
            $table->text('notes')->nullable();
            $table->dateTime('archived_at')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->unique(['company_id', 'name']);
            $table->index(['company_id', 'archived_at', 'name']);
            $table->index(['company_id', 'tax_number']);
        });

        // A counterparty can play several roles (e.g. supplier and carrier).
        Schema::create('counterparty_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('counterparty_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);

            $table->unique(['counterparty_id', 'type']);
            $table->index(['company_id', 'type']);
        });

        Schema::create('counterparty_contacts', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('counterparty_id')->constrained()->cascadeOnDelete();
            // Personal data (KVKK/GDPR): never copied into audit values; erasable via anonymization.
            $table->string('name', 150);
            $table->string('position', 100)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 50)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->dateTime('anonymized_at')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->index(['company_id', 'counterparty_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('counterparty_contacts');
        Schema::dropIfExists('counterparty_types');
        Schema::dropIfExists('counterparties');
    }
};
