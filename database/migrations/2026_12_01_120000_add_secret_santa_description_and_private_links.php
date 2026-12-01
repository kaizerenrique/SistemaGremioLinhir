<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('guild_events', function (Blueprint $table) {
            $table->text('description')->nullable();
        });

        Schema::table('guild_event_participants', function (Blueprint $table) {
            $table->text('share_token')->nullable();
            $table->string('share_token_hash', 64)->nullable();
            $table->unique('share_token_hash', 'gep_share_hash_unique');
        });
    }

    public function down(): void
    {
        Schema::table('guild_event_participants', function (Blueprint $table) {
            $table->dropUnique('gep_share_hash_unique');
            $table->dropColumn(['share_token', 'share_token_hash']);
        });

        Schema::table('guild_events', function (Blueprint $table) {
            $table->dropColumn('description');
        });
    }
};
