<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GuildEvent extends Model
{
    protected $fillable = [
        'type',
        'name',
        'description',
        'location_image_path',
        'created_by',
        'admin_discord_user_id',
        'status',
        'admin_notification_status',
        'admin_notified_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'admin_notified_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(GuildEventParticipant::class);
    }
}
