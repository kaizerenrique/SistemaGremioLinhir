<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReequipmentRequestEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'reequipment_request_id',
        'action',
        'actor_discord_user_id',
        'actor_user_id',
        'notes',
        'created_at',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public function reequipmentRequest()
    {
        return $this->belongsTo(ReequipmentRequest::class);
    }
}
