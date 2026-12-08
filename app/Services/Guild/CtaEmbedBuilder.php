<?php

namespace App\Services\Guild;

use App\Models\Cta;
use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * Builder compartido para los embeds y botones de CTA.
 * Usado por CreateCta (crear) y CtaShow (editar/sincronizar).
 *
 * IMPORTANTE — límites de Discord:
 *   - title            : máx 256
 *   - description      : máx 4096
 *   - field.name       : máx 256
 *   - field.value      : máx 1024  ← el que nos fallaba
 *   - footer.text      : máx 2048
 *   - máx 25 fields por embed
 *   - máx 6000 chars sumando todos los embeds
 */
class CtaEmbedBuilder
{
    /** Límite de Discord para el value de un field. */
    private const FIELD_VALUE_MAX = 1024;

    /** Límite de Discord para el title. */
    private const TITLE_MAX = 256;

    // ================================================================== //
    //                          EMBED PRINCIPAL                            //
    // ================================================================== //

    public static function buildEmbed(Cta $cta, ?string $imageUrl = null): array
    {
        // Asegurar relaciones
        if (!$cta->relationLoaded('composition')) {
            $cta->load('composition.weapons');
        }
        if (!$cta->relationLoaded('participants')) {
            $cta->load('participants');
        }

        $startTs = Carbon::parse($cta->start_time)->utc()->timestamp;
        $endTs   = Carbon::parse($cta->end_time)->utc()->timestamp;

        $asignaciones = $cta->participants
            ->whereNotNull('composition_weapon_id')
            ->mapWithKeys(fn($p) => [$p->composition_weapon_id => $p->user_name])
            ->toArray();

        // ---------------------------------------------------------------
        // Construcción del listado de armas con truncado seguro
        // ---------------------------------------------------------------
        [$armasFields, $asignadas, $totalArmas] = self::buildWeaponsFields($cta, $asignaciones);

        $isCancelled = $cta->status === 'cancelled';
        $isCompleted = $cta->status === 'completed';

        if ($isCancelled) {
            $description = "❌ **Esta CTA ha sido CANCELADA.**\n\n"
                         . "**📍 Ubicación:** {$cta->location}\n"
                         . "**🎭 Composición:** {$cta->composition->name}";
            $color = 0x6D6D6D;
            $title = '❌ [CANCELADA] ' . $cta->title;
        } elseif ($isCompleted) {
            $description = "✅ **Esta CTA ha finalizado.**\n\n"
                         . "**📍 Ubicación:** {$cta->location}\n"
                         . "**🎭 Composición:** {$cta->composition->name}\n\n"
                         . "**Ocupación final:** `{$asignadas}/{$totalArmas}`";
            $color = 0x5CCB45;
            $title = '✅ [COMPLETADA] ' . $cta->title;
        } else {
            $description = "**📍 Ubicación:** {$cta->location}\n"
                         . "**🎭 Composición:** {$cta->composition->name}\n\n"
                         . "**Ocupación:** `{$asignadas}/{$totalArmas}` armas reservadas por staff\n\n"
                         . "🔒 Reservado · ⚪ Disponible para unirse con el botón\n\n"
                         . "> Pulsa **Unirse** para escoger un arma libre. "
                         . "Las armas reservadas (🔒) no se pueden tomar.";
            $color = 0xC54B47;
            $title = '⚔️ ' . $cta->title;
        }

        // Truncar título defensivamente (por si acaso)
        $title = Str::limit($title, self::TITLE_MAX - 3, '…');

        // Truncar description defensivamente
        $description = Str::limit($description, 4096 - 3, '…');

        $embed = [
            'title'       => $title,
            'description' => $description,
            'color'       => $color,
            'timestamp'   => Carbon::now()->toIso8601String(),
            'fields'      => array_merge([
                [
                    'name'   => '⏰ Inicio',
                    'value'  => "<t:{$startTs}:F> (<t:{$startTs}:R>)",
                    'inline' => true,
                ],
                [
                    'name'   => '🏁 Fin',
                    'value'  => "<t:{$endTs}:t>",
                    'inline' => true,
                ],
                [
                    'name'   => '🔔 Recordatorio',
                    'value'  => Str::limit("{$cta->reminder_minutes} min antes", self::FIELD_VALUE_MAX - 3),
                    'inline' => true,
                ],
            ], $armasFields),
            'footer' => [
                'text'     => Str::limit(
                    'Linhir · CTA gestionada por staff',
                    2048 - 3,
                ),
                'icon_url' => asset('imagenes/escudo_512x512.png'),
            ],
        ];

        if ($imageUrl) {
            $embed['image'] = ['url' => $imageUrl];
        }

        return $embed;
    }

    // ================================================================== //
    //                         LISTADO DE ARMAS                            //
    // ================================================================== //

    /**
     * Construye fields separados para que ninguna arma se pierda por el
     * límite de 1024 caracteres por field de Discord.
     *
     * @return array{0: array<int, array{name: string, value: string, inline: bool}>, 1: int, 2: int}
     */
    private static function buildWeaponsFields(Cta $cta, array $asignaciones): array
    {
        $lineas = [];
        $totalArmas = $cta->composition->weapons->count();
        $asignadas = 0;

        foreach ($cta->composition->weapons as $i => $w) {
            $icono = $w->weapon_icon ?? '•';
            $ocupante = $asignaciones[$w->id] ?? null;
            if ($ocupante) {
                $asignadas++;
            }

            $estado = $ocupante
                ? "🔒 **{$ocupante}**"
                : '⚪ *disponible*';

            $lineas[] = '`'.str_pad((string) ($i + 1), 2, ' ', STR_PAD_LEFT)
                      .".` {$icono} {$w->weapon_name} — {$estado}";
        }

        if (empty($lineas)) {
            return [[[
                'name' => '⚔️ Armas y asignación (0/0)',
                'value' => '*Sin armas definidas*',
                'inline' => false,
            ]], 0, 0];
        }

        $chunks = [];
        $current = '';

        foreach ($lineas as $linea) {
            $candidate = $current === '' ? $linea : "{$current}\n{$linea}";

            if (mb_strlen($candidate) > self::FIELD_VALUE_MAX && $current !== '') {
                $chunks[] = $current;
                $current = $linea;
            } else {
                $current = $candidate;
            }
        }

        if ($current !== '') {
            $chunks[] = $current;
        }

        $totalChunks = count($chunks);
        $fields = [];

        foreach ($chunks as $index => $texto) {
            $continuation = $totalChunks > 1
                ? ' ('.($index + 1).'/'.$totalChunks.')'
                : '';

            $fields[] = [
                'name' => "⚔️ Armas y asignación ({$asignadas}/{$totalArmas}){$continuation}",
                'value' => $texto,
                'inline' => false,
            ];
        }

        return [$fields, $asignadas, $totalArmas];
    }

    // ================================================================== //
    //                          BOTONES DE ACCIÓN                          //
    // ================================================================== //

    /**
     * Construye los botones de acción.
     * Devuelve array vacío si la CTA no está scheduled (cancelada/completada).
     */
    public static function buildButtons(Cta $cta): array
    {
        if ($cta->status !== 'scheduled') {
            return [];
        }

        return [[
            'type' => 1,
            'components' => [
                [
                    'type'      => 2,
                    'style'     => 3,
                    'label'     => 'Unirse',
                    'emoji'     => ['name' => '⚔️'],
                    'custom_id' => "linhir:cta:join:{$cta->id}",
                ],
                [
                    'type'      => 2,
                    'style'     => 2,
                    'label'     => 'Ausente',
                    'emoji'     => ['name' => '⏰'],
                    'custom_id' => "linhir:cta:absent:{$cta->id}",
                ],
            ],
        ]];
    }
}
