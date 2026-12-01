<?php

namespace App\Services\Discord;

use App\Models\AuthProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class DiscordGuildMemberService
{
    private const PAGE_LIMIT = 1000;

    /**
     * @return array<int, array{user_id:string, username:string, nickname:string, discriminator:string, roles:array, is_registered:bool, is_bot:bool, avatar:?string}>
     */
    public function allMembers(bool $refresh = false): array
    {
        $token = config('services.discord.bot_token');
        $guildId = config('services.discord.servidor_discord_linhir');

        if (! is_string($token) || $token === '' || ! is_string($guildId) || $guildId === '') {
            throw new RuntimeException('Falta configurar el bot o el servidor de Discord.');
        }

        $cacheKey = "discord_guild_all_members_v2_{$guildId}";
        if ($refresh) {
            Cache::forget($cacheKey);
        }

        return Cache::remember($cacheKey, 300, function () use ($token, $guildId): array {
            $members = [];
            $after = null;
            $registeredIds = AuthProvider::where('provider', 'discord')->pluck('provider_id')->all();

            do {
                $query = ['limit' => self::PAGE_LIMIT];
                if ($after !== null) {
                    $query['after'] = $after;
                }

                try {
                    $response = Http::withToken($token, 'Bot')
                        ->timeout(15)
                        ->get("https://discord.com/api/v10/guilds/{$guildId}/members", $query);
                } catch (ConnectionException $exception) {
                    throw new RuntimeException('No se pudo conectar con Discord para cargar los miembros.', previous: $exception);
                }

                if (! $response->successful()) {
                    throw new RuntimeException("Discord no permitió cargar los miembros (HTTP {$response->status()}).");
                }

                $page = $response->json();
                if (! is_array($page)) {
                    throw new RuntimeException('Discord devolvió una lista de miembros no válida.');
                }

                foreach ($page as $member) {
                    $user = $member['user'] ?? null;
                    if (! is_array($user) || empty($user['id']) || empty($user['username'])) {
                        throw new RuntimeException('Discord devolvió un miembro sin identidad válida.');
                    }

                    $members[] = [
                        'user_id' => (string) $user['id'],
                        'username' => (string) $user['username'],
                        'nickname' => trim((string) ($member['nick'] ?? '')) ?: (string) ($user['global_name'] ?? $user['username']),
                        'discriminator' => (string) ($user['discriminator'] ?? '0'),
                        'roles' => $member['roles'] ?? [],
                        'is_registered' => in_array((string) $user['id'], $registeredIds, true),
                        'is_bot' => (bool) ($user['bot'] ?? false),
                        'avatar' => $user['avatar'] ?? null,
                    ];
                }

                if (count($page) < self::PAGE_LIMIT) {
                    break;
                }

                $lastMember = end($page);
                $nextAfter = $lastMember['user']['id'] ?? null;
                if (! is_string($nextAfter) || $nextAfter === '' || $nextAfter === $after) {
                    throw new RuntimeException('Discord devolvió una paginación inválida de miembros.');
                }
                $after = $nextAfter;
            } while (true);

            return $members;
        });
    }
}
