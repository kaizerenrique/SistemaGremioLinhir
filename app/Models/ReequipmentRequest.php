<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReequipmentRequest extends Model
{
    protected $fillable = [
        'kill_event_id',
        'requested_for_discord_user_id',
        'requested_by_discord_user_id',
        'requested_by_user_id',
        'personaje_id',
        'status',
        'reviewed_by_discord_user_id',
        'reviewed_by_user_id',
        'review_notes',
        'reviewed_at',
        'delivered_by_discord_user_id',
        'delivered_by_user_id',
        'delivery_notes',
        'delivered_at',
    ];

    protected $casts = [
        'reviewed_at' => 'datetime',
        'delivered_at' => 'datetime',
    ];

    public function killEvent()
    {
        return $this->belongsTo(KillEvent::class);
    }

    public function personaje()
    {
        return $this->belongsTo(Personaje::class);
    }

    public function events()
    {
        return $this->hasMany(ReequipmentRequestEvent::class)->orderBy('created_at');
    }
}
