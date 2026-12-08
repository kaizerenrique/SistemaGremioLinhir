<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EventoAsignacionCofre extends Model
{
    public $timestamps = false;

    protected $table = 'eventos_asignaciones_cofres';

    protected $fillable = [
        'asignacion_cofre_id',
        'action',
        'actor_user_id',
        'notes',
        'created_at',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public function assignment()
    {
        return $this->belongsTo(AsignacionCofre::class, 'asignacion_cofre_id');
    }
}
