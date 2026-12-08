<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('propiedades', function (Blueprint $table) {
            $table->string('map_image_path')->nullable();
            $table->foreignId('owner_personaje_id')
                ->nullable()
                ->constrained('personajes')
                ->nullOnDelete();
        });

        Schema::table('edificios', function (Blueprint $table) {
            $table->string('chest_map_image_path')->nullable();
        });

        Schema::create('cofres', function (Blueprint $table) {
            $table->id();
            $table->foreignId('edificio_id')->constrained('edificios')->cascadeOnDelete();
            $table->string('label', 50);
            $table->text('location_description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['edificio_id', 'label'], 'cofres_building_label_unique');
        });

        Schema::create('asignaciones_cofres', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cofre_id')->constrained('cofres')->restrictOnDelete();
            $table->foreignId('personaje_id')->constrained('personajes')->restrictOnDelete();
            $table->foreignId('assigned_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at')->useCurrent();
            $table->timestamp('released_at')->nullable();
            $table->text('release_reason')->nullable();
            $table->timestamps();

            $table->index(['cofre_id', 'released_at'], 'asig_cofre_active_idx');
            $table->index(['personaje_id', 'released_at'], 'asig_personaje_active_idx');
        });

        Schema::create('revisiones_salida_cofres', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asignacion_cofre_id')
                ->constrained('asignaciones_cofres')
                ->cascadeOnDelete();
            $table->string('status', 20)->default('pending');
            $table->string('decision', 20)->nullable();
            $table->foreignId('decided_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['asignacion_cofre_id', 'status'], 'revision_salida_cofre_status_idx');
        });

        Schema::create('eventos_asignaciones_cofres', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asignacion_cofre_id')
                ->constrained('asignaciones_cofres')
                ->cascadeOnDelete();
            $table->string('action', 30);
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('eventos_asignaciones_cofres');
        Schema::dropIfExists('revisiones_salida_cofres');
        Schema::dropIfExists('asignaciones_cofres');
        Schema::dropIfExists('cofres');

        Schema::table('edificios', function (Blueprint $table) {
            $table->dropColumn('chest_map_image_path');
        });

        Schema::table('propiedades', function (Blueprint $table) {
            $table->dropConstrainedForeignId('owner_personaje_id');
            $table->dropColumn('map_image_path');
        });
    }
};
