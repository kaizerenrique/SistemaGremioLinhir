<?php

namespace App\Http\Controllers\Api\Bot;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Personaje;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use App\Models\AlliedGuild;
use App\Services\Albion\AlbionApiService;

class IdentityController extends Controller
{
    protected AlbionApiService $api;

    public function __construct(AlbionApiService $api)
    {
        $this->api = $api;
    }

    /**
     * POST /api/bot/search-character
     */
    public function searchCharacter(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'character_name' => 'required|string|max:50',
        ]);

        try {
            $candidates = $this->api->searchCharacter($validated['character_name']);
        } catch (\Throwable $e) {
            Log::warning('searchCharacter no pudo consultar Albion:', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'reason' => 'No se pudo consultar Albion en este momento.',
            ], 503);
        }

        if ($candidates === null) {
            return response()->json([
                'success' => false,
                'reason' => 'No se pudo consultar Albion en este momento.',
            ], 503);
        }

        $players = collect($candidates)
            ->map(function ($candidate): ?array {
                if (! is_array($candidate) && ! is_object($candidate)) {
                    return null;
                }

                $id = data_get($candidate, 'Id') ?? data_get($candidate, 'id');
                $name = data_get($candidate, 'Name') ?? data_get($candidate, 'name');

                if ($id === null || $name === null) {
                    return null;
                }

                return [
                    'id' => $id,
                    'name' => $name,
                    'guild_name' => data_get($candidate, 'GuildName') ?? data_get($candidate, 'guild_name'),
                    'kill_fame' => (int) (data_get($candidate, 'KillFame') ?? data_get($candidate, 'kill_fame') ?? 0),
                ];
            })
            ->filter()
            ->values();

        return response()->json([
            'success' => true,
            'players' => $players,
        ]);
    }

    /**
     * POST /api/bot/register-character
     */
    public function registerCharacter(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'character_id'            => 'nullable|string|max:64|required_without:character_name',
            'character_name'          => 'nullable|string|max:50|required_without:character_id',
            'discord_user_id'         => 'required|string|max:32',
            'discord_username'        => 'nullable|string|max:100',
            'birthdate'               => 'nullable|date_format:Y-m-d|before_or_equal:today',
            'performed_by_discord_id' => 'nullable|string|max:32',
        ]);

        $character = null;
        $dataSource = 'api';

        try {
            // 1. Resolver el personaje (Lógica DB-First estricta)
            if (!empty($validated['character_id'])) {
                $character = $this->resolveCharacterById($validated['character_id'], $dataSource);
                
                if (!$character) {
                    return $this->rejected('El personaje no existe en Albion o la API está temporalmente caída.');
                }
            } else {
                $character = $this->resolveCharacterByName($validated['character_name'], $dataSource);
                
                // Validar si el helper devolvió un array de error
                if (is_array($character) && isset($character['error'])) {
                    return response()->json($character['error'], $character['status'] ?? 200);
                }
            }

            // 2. ¿Ya está registrado por OTRO Discord user?
            $existing = Personaje::where('Id_albion', $character->Id)->first();

            if ($existing && !empty($existing->discord_user_id) && $existing->discord_user_id !== $validated['discord_user_id']) {
                return $this->rejected("El personaje **{$character->Name}** ya está vinculado a otra cuenta de Discord.");
            }

            $previousState = $this->capturePreviousState($existing);
            $individual = $this->resolveIndividualDecision($character);

            // =====================================================================
            // CORRECCIÓN: Evitar degradar a "false" a un miembro ya registrado
            // =====================================================================
            $isMember = $individual['decision'] === 'member';
            $guildId = $character->GuildId ?? $existing->GuildId ?? null;

            // Si el personaje ya existía en la DB y era miembro, mantenemos su estado
            // a menos que la API (en tiempo real) confirme explícitamente que se fue.
            if ($existing && $existing->miembro && $dataSource === 'db') {
                $isMember = true;
                $guildId = $existing->GuildId; // Conservamos el GuildId de Linhir
            }

            // 3. Persistir vínculo
            $payload = [
                'Name'            => $character->Name,
                'GuildId'         => $guildId,
                'miembro'         => $isMember,
                'allied_guild_id' => $individual['allied_guild_id'],
                'discord_user_id' => $validated['discord_user_id'],
            ];

            // Solo actualizamos la fecha de verificación si de verdad fuimos a la API
            if ($dataSource === 'api') {
                $payload['last_verified_at'] = now();
            }

            if (!empty($validated['birthdate'])) {
                $payload['birthdate'] = $validated['birthdate'];
            }

            Personaje::updateOrCreate(['Id_albion' => $character->Id], $payload);

        } catch (\Throwable $e) {
            // Atrapamos cualquier error (\Exception y \Error) para que el bot NUNCA reciba un 500
            Log::error('registerCharacter falló por API/Datos:', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return $this->rejected(
                'Ocurrió un error interno procesando los datos. ' 
                . 'Si ya estabas registrado, intenta usar /sync. Si eres nuevo, intenta registrarte más tarde.',
                500
            );
        }

        $effective = $this->resolveEffectiveDecision($validated['discord_user_id']);

        return response()->json([
            'success'              => true,
            'decision'             => $effective['decision'],
            'character_decision'   => $individual['decision'],
            'reason'               => $this->reasonFor($effective['decision'], $character),
            'character'            => [
                'name'       => $character->Name,
                'id'         => $character->Id,
                'guild_id'   => $character->GuildId ?? null,
                'guild_name' => $character->GuildName ?? null,
                'birthdate'  => $validated['birthdate'] ?? null,
            ],
            'allied_guild'         => $effective['allied_guild'],
            'previous_state'       => $previousState,
            'guild_pending_allied' => $this->isGuildPendingAllied($character->GuildId ?? null),
            'data_source'          => $dataSource,
        ]);
    }

    /**
     * POST /api/bot/sync-registration
     */
    public function syncRegistration(Request $request): JsonResponse
    {
        $validated = $request->validate(['discord_user_id' => 'required|string|max:32']);

        $personaje = Personaje::where('discord_user_id', $validated['discord_user_id'])->first();

        if (!$personaje) {
            return $this->rejected('Este usuario de Discord no tiene un personaje registrado. Usa `/register start` primero.');
        }

        $previousState = $this->capturePreviousState($personaje);
        $dataSource = 'api';
        $character = null;
        $individual = null;

        try {
            $apiData = $this->api->getCharacter($personaje->Id_albion);
            
            if ($apiData && isset($apiData->Id)) {
                $character = $apiData;
                $individual = $this->resolveIndividualDecision($character);
                
                $personaje->update([
                    'Name' => $character->Name,
                    'GuildId' => $character->GuildId ?? null,
                    'miembro' => $individual['decision'] === 'member',
                    'allied_guild_id' => $individual['allied_guild_id'],
                    'last_verified_at' => now(),
                ]);
            } else {
                throw new \Exception("API no devolvió datos válidos.");
            }
        } catch (\Throwable $e) {
            Log::warning('syncRegistration: fallo API, usando DB fallback', [
                'discord_user_id' => $validated['discord_user_id'],
                'error' => $e->getMessage()
            ]);
            
            $dataSource = 'db_fallback';
            
            $character = (object) [
                'Id' => $personaje->Id_albion,
                'Name' => $personaje->Name,
                'GuildId' => $personaje->GuildId,
                'GuildName' => null,
            ];
            
            $individual = $this->resolveIndividualDecision($character);
        }

        $effective = $this->resolveEffectiveDecision($validated['discord_user_id']);

        return response()->json([
            'success'              => true,
            'decision'             => $effective['decision'],
            'character_decision'   => $individual['decision'],
            'is_member'            => $effective['decision'] === 'member',
            'character'            => [
                'name'       => $character->Name,
                'id'         => $character->Id,
                'guild_id'   => $character->GuildId ?? null,
                'guild_name' => $character->GuildName ?? null,
            ],
            'allied_guild'         => $effective['allied_guild'],
            'previous_state'       => $previousState,
            'guild_pending_allied' => $this->isGuildPendingAllied($character->GuildId ?? null),
            'data_source'          => $dataSource,
        ]);
    }

    /**
     * GET /api/bot/allied-guilds
     */
    public function alliedGuilds(): JsonResponse
    {
        $linhirGuildId = config('app.linhir_gremio_id');

        $query = AlliedGuild::where('active', true)
            ->whereNotNull('tag')
            ->whereNotNull('discord_role_id');

        // Linhir no es aliado de sí mismo: su fila [LH] no debe exponerse al bot
        // como rol de otro gremio. Se conservan las filas sin guild_id.
        if ($linhirGuildId) {
            $query->where(function ($q) use ($linhirGuildId) {
                $q->whereNull('guild_id')->orWhere('guild_id', '!=', $linhirGuildId);
            });
        }

        $guilds = $query->orderBy('guild_name')
            ->get(['guild_id', 'guild_name', 'tag', 'discord_role_id']);

        return response()->json([
            'success' => true,
            'guilds' => $guilds,
        ]);
    }

    /**
     * GET /api/bot/members
     */
    public function listMembers(): JsonResponse
    {
        $guildMembers = Personaje::with('alliedGuild:id,guild_id,guild_name,tag,discord_role_id')
            ->where('miembro', true)
            ->orderBy('Name')
            ->get(['Name', 'Id_albion', 'GuildId', 'allied_guild_id', 'discord_user_id']);

        $linkedToDiscord = Personaje::with('alliedGuild:id,guild_id,guild_name,tag,discord_role_id')
            ->whereNotNull('discord_user_id')
            ->orderBy('Name')
            ->get(['Name', 'Id_albion', 'GuildId', 'allied_guild_id', 'miembro', 'discord_user_id']);

        $guildRegistered = $guildMembers->filter(fn ($personaje) => ! empty($personaje->discord_user_id));
        $guildUnregistered = $guildMembers->filter(fn ($personaje) => empty($personaje->discord_user_id));

        return response()->json([
            'success' => true,
            'guild_id' => config('app.linhir_gremio_id'),
            'totals' => [
                'guild_members' => $guildMembers->count(),
                'linked_total' => $linkedToDiscord->count(),
                'guild_registered' => $guildRegistered->count(),
                'guild_unregistered' => $guildUnregistered->count(),
            ],
            'guild_registered' => $guildRegistered->map(fn ($personaje) => [
                'name' => $personaje->Name,
                'id_albion' => $personaje->Id_albion,
                'discord_user_id' => $personaje->discord_user_id,
                'allied_guild_id' => $personaje->allied_guild_id,
                'allied_guild' => $personaje->alliedGuild ? [
                    'guild_name' => $personaje->alliedGuild->guild_name,
                    'tag' => $personaje->alliedGuild->tag,
                    'discord_role_id' => $personaje->alliedGuild->discord_role_id,
                ] : null,
            ])->values(),
            'guild_unregistered' => $guildUnregistered->map(fn ($personaje) => [
                'name' => $personaje->Name,
                'id_albion' => $personaje->Id_albion,
            ])->values(),
            'all_linked' => $linkedToDiscord->map(fn ($personaje) => [
                'name' => $personaje->Name,
                'id_albion' => $personaje->Id_albion,
                'miembro' => (bool) $personaje->miembro,
                'discord_user_id' => $personaje->discord_user_id,
                'allied_guild_id' => $personaje->allied_guild_id,
                'allied_guild' => $personaje->alliedGuild ? [
                    'guild_name' => $personaje->alliedGuild->guild_name,
                    'tag' => $personaje->alliedGuild->tag,
                    'discord_role_id' => $personaje->alliedGuild->discord_role_id,
                ] : null,
            ])->values(),
        ]);
    }

    /**
     * GET /api/bot/members/{discord_user_id}/balance
     */
    public function balance(string $discordUserId): JsonResponse
    {
        $personaje = Personaje::where('discord_user_id', $discordUserId)
            ->withSum(
                ['movimientosBancarios as ingresos' => fn ($query) => $query->where('tipo', 'ingreso')],
                'monto'
            )
            ->withSum(
                ['movimientosBancarios as egresos' => fn ($query) => $query->where('tipo', 'egreso')],
                'monto'
            )
            ->first();

        if (! $personaje) {
            return response()->json([
                'success' => false,
                'reason' => 'Este usuario no tiene un personaje vinculado. Usa `/register start` primero.',
            ]);
        }

        $ingresos = (int) ($personaje->ingresos ?? 0);
        $egresos = (int) ($personaje->egresos ?? 0);

        return response()->json([
            'success' => true,
            'discord_user_id' => $discordUserId,
            'personaje_name' => $personaje->Name,
            'balance' => $ingresos - $egresos,
            'ingresos' => $ingresos,
            'egresos' => $egresos,
        ]);
    }

    // ================================================================
    //                     HELPERS DE RESOLUCIÓN (DB-FIRST ESTRICTO)
    // ================================================================

    private function resolveCharacterById(string $id, string &$dataSource): ?object
    {
        $dbChar = Personaje::where('Id_albion', $id)->first();

        if ($dbChar) {
            $dataSource = 'db';
            return (object) [
                'Id' => $dbChar->Id_albion,
                'Name' => $dbChar->Name,
                'GuildId' => $dbChar->GuildId,
                'GuildName' => null,
            ];
        }

        try {
            $apiChar = $this->api->getCharacter($id);
            if ($apiChar) {
                $dataSource = 'api';
                return $apiChar;
            }
        } catch (\Throwable $e) {
            throw $e;
        }

        return null;
    }

    private function resolveCharacterByName(string $name, string &$dataSource): object|array
    {
        // Búsqueda en DB ignorando mayúsculas/minúsculas para evitar fallos
        $dbChar = Personaje::whereRaw('LOWER(Name) = ?', [strtolower(trim($name))])->first();
        
        if ($dbChar) {
            $dataSource = 'db';
            return (object) [
                'Id' => $dbChar->Id_albion,
                'Name' => $dbChar->Name,
                'GuildId' => $dbChar->GuildId,
                'GuildName' => null,
            ];
        }

        try {
            $candidates = $this->api->searchCharacter($name);
        } catch (\Throwable $e) {
            Log::warning('resolveCharacterByName no pudo consultar Albion:', [
                'error' => $e->getMessage(),
            ]);

            return [
                'error' => [
                    'success' => false,
                    'reason' => 'No se pudo consultar Albion en este momento.',
                ],
                'status' => 503,
            ];
        }

        if ($candidates === null) {
            return [
                'error' => [
                    'success' => false,
                    'reason' => 'No se pudo consultar Albion en este momento.',
                ],
                'status' => 503,
            ];
        }

        if (empty($candidates)) {
            return ['error' => ['success' => false, 'reason' => "No se encontró el personaje **{$name}** en Albion."]];
        }

        $exactMatches = array_values(array_filter($candidates, function ($candidate) use ($name): bool {
            if (! is_array($candidate) && ! is_object($candidate)) {
                return false;
            }

            $candidateName = data_get($candidate, 'Name') ?? data_get($candidate, 'name');
            $candidateId = data_get($candidate, 'Id') ?? data_get($candidate, 'id');

            return is_string($candidateName)
                && $candidateId !== null
                && strcasecmp($candidateName, $name) === 0;
        }));

        if (count($exactMatches) > 1) {
            return ['error' => [
                'success' => false,
                'ambiguous' => true,
                'reason' => "Se encontraron " . count($exactMatches) . " personajes con ese nombre. Usa `/register search`."
            ]];
        }

        if (count($exactMatches) === 1) {
            $dataSource = 'api';
            $candidate = $exactMatches[0];

            return (object) [
                'Id' => data_get($candidate, 'Id') ?? data_get($candidate, 'id'),
                'Name' => data_get($candidate, 'Name') ?? data_get($candidate, 'name'),
                'GuildId' => data_get($candidate, 'GuildId') ?? data_get($candidate, 'guild_id'),
                'GuildName' => data_get($candidate, 'GuildName') ?? data_get($candidate, 'guild_name'),
            ];
        }

        return ['error' => ['success' => false, 'reason' => "No hay coincidencia exacta para **{$name}**."]];
    }

    // ================================================================
    //                     HELPERS INTERNOS ORIGINALES
    // ================================================================

    private function rejected(string $reason, int $status = 200): JsonResponse
    {
        return response()->json([
            'success'  => false,
            'decision' => 'rejected',
            'reason'   => $reason,
        ], $status);
    }

    private function resolveIndividualDecision(object $character): array
    {
        $linhirGuildId = config('app.linhir_gremio_id');
        $guildId       = $character->GuildId ?? null;

        if ($guildId && $guildId === $linhirGuildId) {
            return ['decision' => 'member', 'allied_guild_id' => null];
        }

        if ($guildId) {
            $allied = AlliedGuild::where('guild_id', $guildId)->where('active', true)->whereNotNull('tag')->whereNotNull('discord_role_id')->first();
            if ($allied) {
                return ['decision' => 'allied', 'allied_guild_id' => $allied->id];
            }
        }

        return ['decision' => 'public', 'allied_guild_id' => null];
    }

    private function resolveEffectiveDecision(string $discordUserId): array
    {
        $linhirGuildId = config('app.linhir_gremio_id');
        $personajes = Personaje::with('alliedGuild')->where('discord_user_id', $discordUserId)->get();

        if ($personajes->isEmpty()) return ['decision' => 'public', 'allied_guild' => null];

        $hasMember = $personajes->contains(fn($p) => $p->GuildId === $linhirGuildId);
        if ($hasMember) return ['decision' => 'member', 'allied_guild' => null];

        // Excluir la fila [LH]: Linhir no es un gremio aliado de sí mismo.
        $bestAllied = $personajes
            ->filter(function ($p) use ($linhirGuildId) {
                if ($p->alliedGuild === null) {
                    return false;
                }

                return ! $linhirGuildId || $p->alliedGuild->guild_id !== $linhirGuildId;
            })
            ->sortByDesc('updated_at')
            ->first();

        if ($bestAllied && $bestAllied->alliedGuild) {
            $g = $bestAllied->alliedGuild;
            return [
                'decision'     => 'allied',
                'allied_guild' => [
                    'guild_id'        => $g->guild_id,
                    'guild_name'      => $g->guild_name,
                    'tag'             => $g->tag,
                    'discord_role_id' => $g->discord_role_id,
                ],
            ];
        }

        return ['decision' => 'public', 'allied_guild' => null];
    }

    private function capturePreviousState(?Personaje $previous): array
    {
        $state = [
            'was_member'                 => (bool) ($previous?->miembro ?? false),
            'was_allied'                 => (bool) ($previous?->allied_guild_id ?? false),
            'previous_allied_role_id'    => null,
            'previous_allied_guild_name' => null,
        ];

        if ($previous?->allied_guild_id) {
            $prevAllied = AlliedGuild::find($previous->allied_guild_id);
            if ($prevAllied) {
                $state['previous_allied_role_id']    = $prevAllied->discord_role_id;
                $state['previous_allied_guild_name'] = $prevAllied->guild_name;
            }
        }
        return $state;
    }

    private function isGuildPendingAllied(?string $guildId): bool
    {
        if (!$guildId) return false;
        if ($guildId === config('app.linhir_gremio_id')) return false;

        return AlliedGuild::where('guild_id', $guildId)
            ->where(function ($q) {
                $q->where('active', false)->orWhereNull('tag')->orWhereNull('discord_role_id');
            })->exists();
    }

    private function reasonFor(string $decision, object $character): string
    {
        return match ($decision) {
            'member' => "¡Bienvenido al gremio Linhir, {$character->Name}!",
            'allied' => "El personaje {$character->Name} pertenece a un gremio aliado de Linhir.",
            default  => "El personaje {$character->Name} no es integrante actual del gremio Linhir.",
        };
    }
}