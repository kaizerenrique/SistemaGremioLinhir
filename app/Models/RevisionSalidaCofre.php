<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RevisionSalidaCofre extends Model
{
    protected $table = 'revisiones_salida_cofres';

    protected $fillable = [
        'asignacion_cofre_id',
        'status',
        'decision',
        'decided_by_user_id',
        'notes',
        'decided_at',
    ];

    protected $casts = [
        'decided_at' => 'datetime',
    ];

    public function assignment()
    {
        return $this->belongsTo(AsignacionCofre::class, 'asignacion_cofre_id');
    }

    public function decidedBy()
    {
        return $this->belongsTo(User::class, 'decided_by_user_id');
    }
}
