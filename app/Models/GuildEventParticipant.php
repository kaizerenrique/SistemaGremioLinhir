<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GuildEventParticipant extends Model
{
    protected $fillable = [
        'personaje_id',
        'recipient_personaje_id',
        'participant_name',
        'recipient_name',
        'participant_discord_user_id',
        'recipient_discord_user_id',
        'location_image_path',
        'share_token',
        'share_token_hash',
        'delivery_status',
        'delivered_at',
    ];

    protected function casts(): array
    {
        return [
            'delivered_at' => 'datetime',
            'share_token' => 'encrypted',
        ];
    }

    public function getShareUrlAttribute(): ?string
    {
        if (! $this->share_token) {
            return null;
        }

        return route('events.secret-santa.result', ['token' => $this->share_token]);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(GuildEvent::class, 'guild_event_id');
    }
}
