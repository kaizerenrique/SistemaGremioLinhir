<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Composition extends Model
{
    protected $fillable = ['name', 'description', 'active'];

    protected $casts = [
        'active' => 'boolean',
    ];

    /**
     * Armas ACTIVAS de la composición.
     *
     * Filtra por active=true para que el editor y las CTAs nuevas
     * solo vean armas vigentes. Armas retiradas (active=false) siguen
     * en BD para preservar el histórico de CTAs pasadas.
     */
    public function weapons(): HasMany
    {
        return $this->hasMany(CompositionWeapon::class)
            ->where('active', true)
            ->orderBy('sort_order');
    }

    /**
     * Todas las armas (activas e inactivas). Uso histórico/auditoría.
     */
    public function allWeapons(): HasMany
    {
        return $this->hasMany(CompositionWeapon::class)
            ->orderBy('sort_order');
    }

    public function uniqueActiveWeapons(?Collection $weapons = null): Collection
    {
        $weapons ??= $this->weapons;

        if ($weapons->isEmpty()) {
            return $weapons;
        }

        $referencedIds = DB::table('cta_participants')
            ->whereIn('composition_weapon_id', $weapons->modelKeys())
            ->distinct()
            ->pluck('composition_weapon_id')
            ->flip();

        $canonicalIds = $weapons
            ->groupBy(fn (CompositionWeapon $weapon) => mb_strtolower(trim($weapon->weapon_name)))
            ->map(function (Collection $duplicates) use ($referencedIds): int {
                return $duplicates
                    ->sort(function (CompositionWeapon $left, CompositionWeapon $right) use ($referencedIds): int {
                        $referenceOrder = ((int) $referencedIds->has($right->id))
                            <=> ((int) $referencedIds->has($left->id));

                        if ($referenceOrder !== 0) {
                            return $referenceOrder;
                        }

                        return [$left->sort_order, $left->id] <=> [$right->sort_order, $right->id];
                    })
                    ->first()
                    ->id;
            })
            ->flip();

        return $weapons
            ->filter(fn (CompositionWeapon $weapon) => $canonicalIds->has($weapon->id))
            ->values();
    }

    public function ctas(): HasMany
    {
        return $this->hasMany(Cta::class);
    }
}
