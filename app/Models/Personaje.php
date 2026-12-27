<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Personaje extends Model
{
    protected $fillable = [
        'user_id',
        'discord_user_id',        
        'Name',
        'Id_albion',
        'GuildId',
        'allied_guild_id', 
        'miembro',
        'birthdate',
        'last_verified_at',
    ];

    protected $casts = [
        'last_verified_at' => 'datetime',
        'miembro' => 'boolean',
    ];

    /**
     * Personajes que pueden ocupar un rol en una CTA: miembros de Linhir y
     * aliados registrados. En ambos casos se exige el Discord vinculado
     * porque cta_participants lo necesita como identificador único.
     *
     * Linhir también figura en allied_guilds, así que descartamos esa fila
     * para no listar como aliados a quienes ya no son del gremio.
     */
    public function scopeAsignablesCta($query)
    {
        $linhirGuildId = (string) config('app.linhir_gremio_id');

        return $query
            ->whereNotNull('discord_user_id')
            ->where(function ($q) use ($linhirGuildId) {
                $q->where('miembro', true)
                    ->orWhere(function ($aliado) use ($linhirGuildId) {
                        $aliado->where('miembro', false)
                            ->whereHas('alliedGuild', function ($gremio) use ($linhirGuildId) {
                                $gremio->where('guild_id', '!=', $linhirGuildId);
                            });
                    });
            });
    }

    public function esAsignableCta(): bool
    {
        if (empty($this->discord_user_id)) {
            return false;
        }

        if ($this->miembro) {
            return true;
        }

        return $this->alliedGuild !== null
            && (string) $this->alliedGuild->guild_id !== (string) config('app.linhir_gremio_id');
    }

    /** Etiqueta para distinguir miembros de Linhir y aliados en las CTAs. */
    public function getGremioCtaAttribute(): ?string
    {
        if ($this->miembro) {
            return 'Linhir';
        }

        $aliado = $this->alliedGuild;

        if (! $aliado) {
            return null;
        }

        return $aliado->tag ?: $aliado->guild_name;
    }

    public function user(){
        return $this->belongsTo(User::class);
    }

    public function alliedGuild()
    {
        return $this->belongsTo(AlliedGuild::class);
    }

    public function lifetimeStatistics()
    {
        return $this->hasOne(LifetimeStatistics::class, 'personaje_id');
    }

    public function movimientosBancarios()
    {
        return $this->hasMany(BancoGremial::class);
    }

    public function reequipmentRequests()
    {
        return $this->hasMany(ReequipmentRequest::class);
    }

    public function chestAssignments()
    {
        return $this->hasMany(AsignacionCofre::class);
    }

    public function personalProperties()
    {
        return $this->hasMany(Propiedades::class, 'owner_personaje_id');
    }

    public function saldoActual()
    {
        // Si ya se cargaron los sums con withSum, úsalos
        if (isset($this->attributes['ingresos']) && isset($this->attributes['egresos'])) {
            return (int) $this->attributes['ingresos'] - (int) $this->attributes['egresos'];
        }
        
        // Si no, calcula el saldo con una consulta optimizada
        $ingresos = $this->movimientosBancarios()->where('tipo', 'ingreso')->sum('monto');
        $egresos = $this->movimientosBancarios()->where('tipo', 'egreso')->sum('monto');
        
        return $ingresos - $egresos;
    }
    
}
