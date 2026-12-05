<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Push tokens are stored encrypted, so they cannot be looked up by value. Their SHA-256 is
 * kept beside them: a token moves to the device that last sent it, and is forgotten by it,
 * so a phone signed in by someone else stops receiving the first person's messages (decision 67).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_devices', function (Blueprint $table) {
            $table->char('push_token_hash', 64)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('user_devices', function (Blueprint $table) {
            $table->dropColumn('push_token_hash');
        });
    }
};
