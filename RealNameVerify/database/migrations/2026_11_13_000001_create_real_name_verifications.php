<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('real_name_verifications', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id')->unique();
            $table->uuid('session_id')->nullable()->unique();
            $table->char('vendor_data', 64)->nullable();
            $table->uuid('workflow_id')->nullable();
            $table->string('status', 32)->nullable();
            // The hosted URL is a bearer capability; it must only contain Crypt ciphertext here.
            $table->text('session_url')->nullable();
            $table->unsignedBigInteger('consent_at')->nullable();
            $table->char('attempts_day', 10)->nullable(); // YYYY-MM-DD, always UTC.
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedBigInteger('verified_at')->nullable();
            $table->unsignedBigInteger('last_checked_at')->nullable();
            $table->unsignedBigInteger('last_refresh_attempt_at')->nullable();
            $table->string('last_event_id', 191)->nullable();
            $table->unsignedBigInteger('sync_requested_at')->nullable();
            $table->unsignedBigInteger('next_sync_at')->nullable()->index();
            $table->unsignedBigInteger('created_at');
            $table->unsignedBigInteger('updated_at');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('real_name_verifications');
    }
};
