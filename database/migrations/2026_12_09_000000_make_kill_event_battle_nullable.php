<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('kill_events', function (Blueprint $table) {
                $table->dropForeign(['battle_id']);
            });
        }

        Schema::table('kill_events', function (Blueprint $table) {
            $table->unsignedBigInteger('battle_id')->nullable()->change();
        });

        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('kill_events', function (Blueprint $table) {
                $table->foreign('battle_id')->references('id')->on('battles')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        DB::table('kill_events')->whereNull('battle_id')->delete();

        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('kill_events', function (Blueprint $table) {
                $table->dropForeign(['battle_id']);
            });
        }

        Schema::table('kill_events', function (Blueprint $table) {
            $table->unsignedBigInteger('battle_id')->nullable(false)->change();
        });

        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('kill_events', function (Blueprint $table) {
                $table->foreign('battle_id')->references('id')->on('battles')->cascadeOnDelete();
            });
        }
    }
};
