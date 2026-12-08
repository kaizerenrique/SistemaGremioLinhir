<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Edificio extends Model
{
    protected $table = 'edificios';

    protected $fillable = [
        'propiedad_id',
        'numero_edificio',
        'nombre',
        'tipo',
        'capacidad_max_cofres',
        'coordenadas',
        'descripcion_posicion',
        'activo',
        'notas',
        'chest_map_image_path',
    ];

    protected $casts = [
        'activo' => 'boolean',
    ];

    public function property()
    {
        return $this->belongsTo(Propiedades::class, 'propiedad_id');
    }

    public function chests()
    {
        return $this->hasMany(Cofre::class, 'edificio_id');
    }
}
