<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_sequences', function (Blueprint $table) {
            $table->string('name', 40)->primary();
            $table->unsignedBigInteger('value')->default(0);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('status', 20);
            $table->dateTime('period_start');
            $table->dateTime('period_end');
            $table->integer('subtotal_cents');
            $table->unsignedInteger('credit_applied_cents')->default(0);
            $table->unsignedInteger('total_cents');
            $table->string('currency', 3);
            $table->dateTime('issued_at');
            $table->dateTime('paid_at')->nullable();
            $table->dateTime('voided_at')->nullable();
            $table->timestamps();

            // One invoice of a given type per subscription period: the backstop for idempotent generation.
            $table->unique(['subscription_id', 'type', 'period_start'], 'invoices_period_unique');
            $table->index(['user_id', 'issued_at']);
            $table->index(['subscription_id', 'status']);
        });

        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('description', 200);
            $table->integer('amount_cents');
            $table->unsignedSmallInteger('position')->default(0);
        });

        Schema::create('payment_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('attempt_number');
            $table->string('status', 12);
            $table->unsignedInteger('amount_cents');
            $table->string('failure_reason', 120)->nullable();
            $table->dateTime('attempted_at');

            $table->unique(['invoice_id', 'attempt_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_attempts');
        Schema::dropIfExists('invoice_lines');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('invoice_sequences');
    }
};
