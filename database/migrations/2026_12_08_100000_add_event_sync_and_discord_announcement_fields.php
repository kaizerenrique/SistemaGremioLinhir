<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('battles', function (Blueprint $table) {
            $table->timestamp('events_synced_at')->nullable()->index();
        });

        Schema::table('kill_events', function (Blueprint $table) {
            $table->string('discord_announcement_channel_id')->nullable();
            $table->string('discord_announcement_message_id')->nullable();
            $table->timestamp('discord_announced_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('kill_events', function (Blueprint $table) {
            $table->dropIndex(['discord_announced_at']);
            $table->dropColumn([
                'discord_announcement_channel_id',
                'discord_announcement_message_id',
                'discord_announced_at',
            ]);
        });

        Schema::table('battles', function (Blueprint $table) {
            $table->dropIndex(['events_synced_at']);
            $table->dropColumn('events_synced_at');
        });
    }
};
