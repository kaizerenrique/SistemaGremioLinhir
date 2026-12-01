<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('guild_events')) {
            Schema::create('guild_events', function (Blueprint $table) {
                $table->id();
                $table->string('type')->default('secret_santa');
                $table->string('name');
                $table->string('location_image_path');
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('admin_discord_user_id')->nullable();
                $table->string('status')->default('draft');
                $table->string('admin_notification_status')->default('pending');
                $table->timestamp('admin_notified_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();

                $table->index(['type', 'status']);
            });
        }

        if (! Schema::hasTable('guild_event_participants')) {
            Schema::create('guild_event_participants', function (Blueprint $table) {
                $table->id();
                $table->foreignId('guild_event_id')->constrained()->cascadeOnDelete();
                $table->foreignId('personaje_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('recipient_personaje_id')->nullable()->constrained('personajes')->nullOnDelete();
                $table->string('participant_name');
                $table->string('recipient_name');
                $table->string('participant_discord_user_id');
                $table->string('recipient_discord_user_id');
                $table->string('delivery_status')->default('pending');
                $table->timestamp('delivered_at')->nullable();
                $table->timestamps();

                $table->unique(['guild_event_id', 'participant_discord_user_id'], 'gep_participant_unique');
                $table->unique(['guild_event_id', 'recipient_discord_user_id'], 'gep_recipient_unique');
            });
        }

        if (! Schema::hasIndex('guild_event_participants', ['guild_event_id', 'participant_discord_user_id'], 'unique')) {
            Schema::table('guild_event_participants', function (Blueprint $table) {
                $table->unique(['guild_event_id', 'participant_discord_user_id'], 'gep_participant_unique');
            });
        }

        if (! Schema::hasIndex('guild_event_participants', ['guild_event_id', 'recipient_discord_user_id'], 'unique')) {
            Schema::table('guild_event_participants', function (Blueprint $table) {
                $table->unique(['guild_event_id', 'recipient_discord_user_id'], 'gep_recipient_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('guild_event_participants');
        Schema::dropIfExists('guild_events');
    }
};
