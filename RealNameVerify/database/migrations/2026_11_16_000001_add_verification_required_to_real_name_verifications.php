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
            $table->boolean('verification_required')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('real_name_verifications', function (Blueprint $table): void {
            $table->dropColumn('verification_required');
        });
    }
};
