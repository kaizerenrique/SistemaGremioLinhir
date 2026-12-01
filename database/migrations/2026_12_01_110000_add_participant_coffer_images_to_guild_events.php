<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('guild_events', function (Blueprint $table) {
            $table->string('location_image_path')->nullable()->change();
        });

        Schema::table('guild_event_participants', function (Blueprint $table) {
            $table->string('location_image_path')->nullable();
        });
    }

    public function down(): void
    {
        DB::table('guild_events')
            ->whereNull('location_image_path')
            ->select('id')
            ->orderBy('id')
            ->get()
            ->each(function (object $event): void {
                $imagePath = DB::table('guild_event_participants')
                    ->where('guild_event_id', $event->id)
                    ->whereNotNull('location_image_path')
                    ->value('location_image_path');

                if (! is_string($imagePath)) {
                    throw new RuntimeException("No se puede revertir el evento {$event->id}: no tiene una imagen de cofre.");
                }

                DB::table('guild_events')
                    ->where('id', $event->id)
                    ->update(['location_image_path' => $imagePath]);
            });

        Schema::table('guild_event_participants', function (Blueprint $table) {
            $table->dropColumn('location_image_path');
        });

        Schema::table('guild_events', function (Blueprint $table) {
            $table->string('location_image_path')->nullable(false)->change();
        });
    }
};
