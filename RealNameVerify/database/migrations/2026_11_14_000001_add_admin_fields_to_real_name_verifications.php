<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('real_name_verifications', function (Blueprint $table): void {
            // Didit decision environment that produced the current reduced state; never trusted alone.
            $table->string('environment', 16)->nullable();
            // Crypt ciphertext of the minimal identity snapshot (name, document number, type, country, birth date).
            $table->text('identity_ciphertext')->nullable();
            $table->unsignedBigInteger('identity_synced_at')->nullable();
            // Administrator override. It never rewrites the provider status or verified_at.
            $table->string('manual_status', 16)->nullable();
            $table->string('manual_reason', 191)->nullable();
            $table->unsignedBigInteger('manual_by')->nullable();
            $table->unsignedBigInteger('manual_at')->nullable();
            $table->string('last_admin_action', 32)->nullable();
            $table->string('last_admin_reason', 191)->nullable();
            $table->unsignedBigInteger('last_admin_at')->nullable();
            $table->index('manual_status');
        });
    }

    public function down(): void
    {
        Schema::table('real_name_verifications', function (Blueprint $table): void {
            $table->dropIndex(['manual_status']);
            $table->dropColumn([
                'environment', 'identity_ciphertext', 'identity_synced_at',
                'manual_status', 'manual_reason', 'manual_by', 'manual_at',
                'last_admin_action', 'last_admin_reason', 'last_admin_at',
            ]);
        });
    }
};
