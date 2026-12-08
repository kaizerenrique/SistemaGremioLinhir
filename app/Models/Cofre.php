<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Cofre extends Model
{
    protected $table = 'cofres';

    protected $fillable = [
        'edificio_id',
        'label',
        'location_description',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function building()
    {
        return $this->belongsTo(Edificio::class, 'edificio_id');
    }

    public function assignments()
    {
        return $this->hasMany(AsignacionCofre::class, 'cofre_id');
    }

    public function activeAssignments()
    {
        return $this->assignments()->whereNull('released_at');
    }
}
