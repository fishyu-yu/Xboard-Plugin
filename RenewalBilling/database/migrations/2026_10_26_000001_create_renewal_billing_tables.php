<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('renewal_billing_invoices', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('plan_id');
            $table->string('plan_name');
            $table->string('period', 32);
            $table->unsignedInteger('due_at');
            $table->unsignedInteger('subtotal_amount');
            $table->unsignedTinyInteger('discount_rate')->default(0);
            $table->unsignedInteger('amount_due');
            $table->string('status', 16)->default('unpaid');
            $table->unsignedBigInteger('order_id')->nullable()->unique();
            $table->unsignedInteger('created_at');
            $table->unsignedInteger('updated_at');
            $table->unique(['user_id', 'due_at'], 'rb_user_due_unique');
            $table->index(['status', 'due_at']);
        });
        Schema::create('renewal_billing_receipts', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('order_id')->unique();
            $table->unsignedBigInteger('user_id');
            $table->string('order_no');
            $table->string('plan_name');
            $table->string('period', 32);
            $table->unsignedInteger('amount_paid');
            $table->unsignedInteger('balance_amount')->default(0);
            $table->unsignedInteger('handling_amount')->default(0);
            $table->unsignedInteger('paid_at');
            $table->unsignedInteger('created_at');
        });
        Schema::create('renewal_billing_deliveries', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('event_key')->unique();
            $table->string('kind', 24);
            $table->unsignedBigInteger('subject_id');
            $table->string('status', 16)->default('pending');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->unsignedInteger('sent_at')->nullable();
            $table->unsignedInteger('created_at');
            $table->unsignedInteger('updated_at');
            $table->index(['status', 'attempts']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('renewal_billing_deliveries');
        Schema::dropIfExists('renewal_billing_receipts');
        Schema::dropIfExists('renewal_billing_invoices');
    }
};
