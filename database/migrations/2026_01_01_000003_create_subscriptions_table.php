<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained();
            $table->string('status', 20);
            $table->string('payment_token', 40);
            $table->dateTime('trial_ends_at')->nullable();
            $table->dateTime('billing_anchor_at');
            $table->dateTime('current_period_start');
            $table->dateTime('current_period_end');
            $table->boolean('cancel_at_period_end')->default(false);
            $table->dateTime('canceled_at')->nullable();
            $table->dateTime('ended_at')->nullable();
            $table->unsignedInteger('credit_cents')->default(0);
            $table->dateTime('dunning_started_at')->nullable();
            $table->unsignedTinyInteger('dunning_attempts')->default(0);
            $table->dateTime('next_retry_at')->nullable();
            $table->dateTime('renewal_reminded_for')->nullable();
            $table->timestamps();

            $table->index(['status', 'current_period_end']);
            $table->index(['status', 'next_retry_at']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
    }
};
