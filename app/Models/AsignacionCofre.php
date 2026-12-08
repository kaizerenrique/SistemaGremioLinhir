<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AsignacionCofre extends Model
{
    protected $table = 'asignaciones_cofres';

    protected $fillable = [
        'cofre_id',
        'personaje_id',
        'assigned_by_user_id',
        'assigned_at',
        'released_at',
        'release_reason',
    ];

    protected $casts = [
        'assigned_at' => 'datetime',
        'released_at' => 'datetime',
    ];

    public function chest()
    {
        return $this->belongsTo(Cofre::class, 'cofre_id');
    }

    public function character()
    {
        return $this->belongsTo(Personaje::class, 'personaje_id');
    }

    public function assignedBy()
    {
        return $this->belongsTo(User::class, 'assigned_by_user_id');
    }

    public function reviews()
    {
        return $this->hasMany(RevisionSalidaCofre::class, 'asignacion_cofre_id');
    }

    public function events()
    {
        return $this->hasMany(EventoAsignacionCofre::class, 'asignacion_cofre_id')->orderBy('created_at');
    }
}
