<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Propiedades extends Model
{
    protected $table = 'propiedades';

    protected $fillable = [
        'name',
        'type',
        'description',
        'is_active',
        'owner_personaje_id',
        'map_image_path',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function ownerCharacter()
    {
        return $this->belongsTo(Personaje::class, 'owner_personaje_id');
    }

    public function buildings()
    {
        return $this->hasMany(Edificio::class, 'propiedad_id');
    }
}
