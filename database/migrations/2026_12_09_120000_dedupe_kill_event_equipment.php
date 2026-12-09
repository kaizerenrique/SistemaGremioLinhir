<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Elimina filas repetidas del mismo evento/rol/slot, conservando la última.
        DB::statement(
            'delete from kill_event_equipment where id not in (
                select keep_id from (
                    select max(id) as keep_id
                    from kill_event_equipment
                    group by kill_event_id, player_role, slot
                ) as keep
            )'
        );

        if (! Schema::hasIndex('kill_event_equipment', 'kee_event_role_slot_unique')) {
            Schema::table('kill_event_equipment', function (Blueprint $table) {
                $table->unique(
                    ['kill_event_id', 'player_role', 'slot'],
                    'kee_event_role_slot_unique'
                );
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('kill_event_equipment', 'kee_event_role_slot_unique')) {
            Schema::table('kill_event_equipment', function (Blueprint $table) {
                $table->dropUnique('kee_event_role_slot_unique');
            });
        }
    }
};
