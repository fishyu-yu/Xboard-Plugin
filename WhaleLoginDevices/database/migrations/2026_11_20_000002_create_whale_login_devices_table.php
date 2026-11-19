<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $db = DB::connection();
        if (in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            // Put the foreign key in the CREATE statement so MySQL/MariaDB cannot
            // leave the metadata table without its cascade after a failed ALTER.
            $grammar = $db->getQueryGrammar();
            $table = $grammar->wrapTable('whale_login_devices');
            $tokens = $grammar->wrapTable('personal_access_tokens');
            $db->statement("CREATE TABLE $table (
                token_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
                login_ip VARCHAR(45) NULL,
                user_agent VARCHAR(512) NULL,
                client_type VARCHAR(7) NOT NULL,
                FOREIGN KEY (token_id) REFERENCES $tokens (id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4");
            return;
        }
        $db->getSchemaBuilder()->create('whale_login_devices', function (Blueprint $table): void {
            $table->foreignId('token_id')->primary()->constrained('personal_access_tokens')->cascadeOnDelete();
            $table->string('login_ip', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->string('client_type', 7);
        });
    }

    public function down(): void
    {
        DB::connection()->getSchemaBuilder()->dropIfExists('whale_login_devices');
    }
};
