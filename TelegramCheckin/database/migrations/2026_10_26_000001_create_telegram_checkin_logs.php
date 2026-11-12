<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('telegram_checkin_logs', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id');
            $table->bigInteger('telegram_id');
            $table->date('checkin_date');
            $table->unsignedBigInteger('reward_bytes');
            $table->unsignedInteger('created_at');
            $table->unique(['user_id', 'checkin_date'], 'tg_checkin_user_date_unique');
            $table->index('telegram_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_checkin_logs');
    }
};
