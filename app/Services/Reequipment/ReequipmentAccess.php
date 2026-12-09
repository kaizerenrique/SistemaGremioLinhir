<?php

namespace App\Services\Reequipment;

use App\Models\User;

class ReequipmentAccess
{
    public function allows(?User $user): bool
    {
        return $user !== null
            && ($user->can('manage_reequipments')
                || $user->hasAnyRole(['Administrador', 'Oficial', 'Sub-Oficial']));
    }

    /**
     * Misma regla que en la web, resuelta desde el Discord del actor.
     */
    public function allowsDiscordId(?string $discordUserId): bool
    {
        if (! $discordUserId) {
            return false;
        }

        $user = User::query()
            ->whereHas('authProviders', fn ($query) => $query
                ->where('provider', 'discord')
                ->where('provider_id', $discordUserId))
            ->first();

        return $this->allows($user);
    }
}
