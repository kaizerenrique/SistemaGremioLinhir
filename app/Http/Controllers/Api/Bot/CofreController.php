<?php

namespace App\Http\Controllers\Api\Bot;

use App\Http\Controllers\Controller;
use App\Models\AsignacionCofre;
use App\Models\Personaje;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CofreController extends Controller
{
    public function member(string $discordUserId): JsonResponse
    {
        if (! ctype_digit($discordUserId)) {
            return response()->json(['message' => 'El ID de Discord no es válido.'], 422);
        }

        if (! config('app.linhir_gremio_id')) {
            return response()->json(['message' => 'El gremio Linhir no está configurado.'], 503);
        }

        $characters = Personaje::query()
            ->where('GuildId', config('app.linhir_gremio_id'))
            ->where('miembro', true)
            ->where(function ($query) use ($discordUserId) {
                $query->where('discord_user_id', $discordUserId)
                    ->orWhereHas('user.authProviders', fn ($providerQuery) => $providerQuery
                        ->where('provider', 'discord')
                        ->where('provider_id', $discordUserId));
            })
            ->orderBy('Name')
            ->get();

        return response()->json([
            'data' => $characters->map(fn (Personaje $character) => $this->characterData($character))->values(),
        ]);
    }

    public function searchCharacters(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => 'required|string|min:2|max:80',
        ]);

        if (! config('app.linhir_gremio_id')) {
            return response()->json(['message' => 'El gremio Linhir no está configurado.'], 503);
        }

        $characters = Personaje::query()
            ->where('GuildId', config('app.linhir_gremio_id'))
            ->where('miembro', true)
            ->where('Name', 'like', '%'.$validated['q'].'%')
            ->orderBy('Name')
            ->limit(25)
            ->get(['id', 'Name', 'Id_albion']);

        return response()->json([
            'data' => $characters->map(fn (Personaje $character) => [
                'id' => $character->id,
                'name' => $character->Name,
                'albion_id' => $character->Id_albion,
            ])->values(),
        ]);
    }

    public function character(string $albionId): JsonResponse
    {
        if (! config('app.linhir_gremio_id')) {
            return response()->json(['message' => 'El gremio Linhir no está configurado.'], 503);
        }

        $character = Personaje::query()
            ->where('Id_albion', $albionId)
            ->where('GuildId', config('app.linhir_gremio_id'))
            ->where('miembro', true)
            ->firstOrFail();

        return response()->json([
            'data' => $this->characterData($character),
        ]);
    }

    private function characterData(Personaje $character): array
    {
        $assignments = AsignacionCofre::query()
            ->where('personaje_id', $character->id)
            ->whereNull('released_at')
            ->whereHas('chest', fn ($query) => $query->where('is_active', true))
            ->whereHas('chest.building', fn ($query) => $query->where('activo', true))
            ->whereHas('chest.building.property', fn ($query) => $query->where('is_active', true))
            ->with([
                'chest.activeAssignments.character',
                'chest.building.property',
            ])
            ->get()
            ->map(function (AsignacionCofre $assignment) use ($character): array {
                $chest = $assignment->chest;
                $building = $chest->building;
                $property = $building->property;

                return [
                    'chest' => [
                        'id' => $chest->id,
                        'label' => $chest->label,
                        'location_description' => $chest->location_description,
                        'coassigned_characters' => $chest->activeAssignments
                            ->filter(fn (AsignacionCofre $activeAssignment) => (string) $activeAssignment->personaje_id !== (string) $character->id)
                            ->map(fn (AsignacionCofre $activeAssignment) => $activeAssignment->character ? [
                                'id' => $activeAssignment->character->id,
                                'name' => $activeAssignment->character->Name,
                                'albion_id' => $activeAssignment->character->Id_albion,
                            ] : null)
                            ->filter()
                            ->values(),
                    ],
                    'building' => [
                        'number' => $building->numero_edificio,
                        'name' => $building->nombre,
                        'description' => $building->descripcion_posicion,
                        'map_image_url' => $building->chest_map_image_path
                            ? route('api.bot.chests.buildings.map', ['building' => $building->id])
                            : null,
                    ],
                    'property' => [
                        'name' => $property->name,
                        'type' => $property->type,
                        'description' => $property->description,
                        'map_image_url' => $property->map_image_path
                            ? route('api.bot.chests.properties.map', ['property' => $property->id])
                            : null,
                    ],
                ];
            })
            ->values()
            ->all();

        return [
            'character' => [
                'id' => $character->id,
                'name' => $character->Name,
                'albion_id' => $character->Id_albion,
            ],
            'assignments' => $assignments,
        ];
    }
}
