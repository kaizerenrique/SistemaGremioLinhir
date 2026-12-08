<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('reequipment_requests')) {
            Schema::create('reequipment_requests', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('kill_event_id')->unique();
                $table->string('requested_for_discord_user_id', 32);
                $table->string('requested_by_discord_user_id', 32)->nullable();
                $table->foreignId('requested_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('personaje_id')->nullable()->constrained('personajes')->nullOnDelete();
                $table->string('status', 20)->default('pending')->index();
                $table->string('reviewed_by_discord_user_id', 32)->nullable();
                $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->text('review_notes')->nullable();
                $table->timestamp('reviewed_at')->nullable();
                $table->string('delivered_by_discord_user_id', 32)->nullable();
                $table->foreignId('delivered_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->text('delivery_notes')->nullable();
                $table->timestamp('delivered_at')->nullable();
                $table->timestamps();

                $table->foreign('kill_event_id')->references('id')->on('kill_events')->cascadeOnDelete();
                $table->index(['requested_for_discord_user_id', 'status']);
            });
        }

        if (! Schema::hasTable('reequipment_request_events')) {
            Schema::create('reequipment_request_events', function (Blueprint $table) {
                $table->id();
                $table->foreignId('reequipment_request_id')
                    ->constrained('reequipment_requests')
                    ->cascadeOnDelete();
                $table->string('action', 20);
                $table->string('actor_discord_user_id', 32)->nullable();
                $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->text('notes')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(
                    ['reequipment_request_id', 'created_at'],
                    'reequip_req_events_req_created_at_idx'
                );
            });
        }

        if (! Schema::hasIndex('reequipment_request_events', 'reequip_req_events_req_created_at_idx')) {
            Schema::table('reequipment_request_events', function (Blueprint $table) {
                $table->index(
                    ['reequipment_request_id', 'created_at'],
                    'reequip_req_events_req_created_at_idx'
                );
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reequipment_request_events');
        Schema::dropIfExists('reequipment_requests');
    }
};
