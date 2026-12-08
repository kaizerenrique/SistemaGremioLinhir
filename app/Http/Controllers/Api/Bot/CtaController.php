<?php

namespace App\Http\Controllers\Api\Bot;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Cta;
use App\Services\Guild\CtaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class CtaController extends Controller
{
    public function __construct(private CtaService $service) {}

    /** POST /api/bot/ctas — Crear CTA desde el bot */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'composition_id'        => 'required|exists:compositions,id',
            'title'                 => 'required|string|max:120',
            'location'              => 'required|string|max:120',
            'start_time'            => 'required|date',
            'end_time'              => 'required|date',
            'visibility'            => 'nullable|in:linhir,alliance',
            'loot_type'             => 'nullable|in:full_split,taxed_split,pro_guild',
            'announce_at'           => 'nullable|date',
            'announced'             => 'nullable|boolean',
            'reminder_minutes'      => 'nullable|integer|min:1|max:120',
            'discord_message_id'    => 'nullable|string',
            'discord_channel_id'    => 'nullable|string',
            'discord_event_id'      => 'nullable|string',
            'discord_role_id'       => 'nullable|string',
            'created_by_discord_id' => 'required|string',
            'created_by_name'       => 'required|string',
        ]);

        try {
            $cta = $this->service->create($data);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'reason'  => collect($e->errors())->flatten()->first(),
            ], 200);
        }

        return response()->json([
            'success' => true,
            'cta_id'  => $cta->id,
        ]);
    }

    /** GET /api/bot/ctas/pending-announcements */
    public function pendingAnnouncements(): JsonResponse
    {
        $ctas = Cta::with([
            'composition:id,name',
            'composition.weapons:id,composition_id,weapon_name,weapon_icon,sort_order',
        ])
            ->where('announced', false)
            ->where('announce_at', '<=', now())
            ->orderBy('announce_at')
            ->limit(20)
            ->get();

        return response()->json(['success' => true, 'ctas' => $ctas]);
    }

    /** POST /api/bot/ctas/{id}/mark-announced */
    public function markAnnounced(int $id, Request $request): JsonResponse
    {
        $data = $request->validate([
            'discord_message_id' => 'required|string',
            'discord_channel_id' => 'required|string',
        ]);

        $cta = Cta::find($id);
        if (!$cta) return response()->json(['success' => false, 'reason' => 'CTA no encontrada.'], 200);

        $cta->update([
            'announced' => true,
            'discord_message_id' => $data['discord_message_id'],
            'discord_channel_id' => $data['discord_channel_id'],
        ]);

        return response()->json(['success' => true]);
    }

    /** POST /api/bot/ctas/{id}/voice-channel */
    public function updateVoiceChannel(int $id, Request $request): JsonResponse
    {
        $data = $request->validate(['discord_voice_channel_id' => 'required|string']);
        $cta = Cta::find($id);
        if (!$cta) return response()->json(['success' => false, 'reason' => 'CTA no encontrada.'], 200);

        $cta->update(['discord_voice_channel_id' => $data['discord_voice_channel_id']]);
        return response()->json(['success' => true]);
    }

    /** GET /api/bot/ctas/active */
    public function active(): JsonResponse
    {
        $ctas = Cta::with('composition:id,name')
            ->where('status', 'scheduled')
            ->where('start_time', '>', now())
            ->orderBy('start_time')
            ->get([
                'id',
                'title',
                'location',
                'visibility',
                'start_time',
                'end_time',
                'composition_id',
                'discord_message_id',
                'discord_channel_id',
                'discord_voice_channel_id',
                'discord_event_id',
                'discord_role_id'
            ]);

        return response()->json(['success' => true, 'ctas' => $ctas]);
    }

    /** GET /api/bot/ctas/{id} */
    public function show(int $id): JsonResponse
    {
        $cta = Cta::with([
            'composition.weapons',
            'participants.weapon',
        ])->find($id);

        if (!$cta) {
            return response()->json(['success' => false, 'reason' => 'CTA no encontrada.'], 200);
        }

        return response()->json(['success' => true, 'cta' => $cta]);
    }

    /** POST /api/bot/ctas/{id}/join */
    public function join(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'discord_user_id' => 'required|string',
            'user_name'       => 'required|string',
            'weapon_id'       => 'required|integer|exists:composition_weapons,id',
        ]);

        try {
            $p = $this->service->join(
                $id,
                $data['discord_user_id'],
                $data['user_name'],
                $data['weapon_id']
            );
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'reason'  => collect($e->errors())->flatten()->first(),
            ], 200);
        }

        return response()->json(['success' => true, 'participant' => $p]);
    }

    /** POST /api/bot/ctas/{id}/absent */
    public function absent(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'discord_user_id' => 'required|string',
        ]);

        $this->service->markAbsent($id, $data['discord_user_id']);

        return response()->json(['success' => true]);
    }

    /** POST /api/bot/ctas/{id}/cancel */
    public function cancel(int $id): JsonResponse
    {
        $this->service->cancel($id);
        return response()->json(['success' => true]);
    }

    /** GET /api/bot/ctas/pending-reminders */
    public function pendingReminders(): JsonResponse
    {
        $ctas = $this->service->pendingReminders();

        // Añadimos participantes confirmados para que el bot pueda mandarles DM
        $ctas->load('confirmedParticipants:id,cta_id,discord_user_id,user_name');

        return response()->json(['success' => true, 'ctas' => $ctas]);
    }

    /** POST /api/bot/ctas/{id}/reminder-sent */
    public function markReminderSent(int $id): JsonResponse
    {
        $this->service->markReminderSent($id);
        return response()->json(['success' => true]);
    }

    /**
     * GET /api/bot/ctas?status=&paid=&limit=&offset=&order=
     *
     * Listado paginado de CTAs con filtros opcionales.
     */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => 'nullable|in:scheduled,cancelled,completed',
            'paid'   => 'nullable|boolean',
            'limit'  => 'nullable|integer|min:1|max:100',
            'offset' => 'nullable|integer|min:0',
            'order'  => 'nullable|in:asc,desc',
        ]);

        $query = Cta::with('composition:id,name')
            ->withCount([
                'participants as confirmed_count' => fn($q) => $q->where('status', 'confirmed'),
            ]);

        if (!empty($data['status'])) {
            $query->where('status', $data['status']);
        }
        if (isset($data['paid'])) {
            $query->where('paid', (bool) $data['paid']);
        }

        $limit  = (int) ($data['limit']  ?? 20);
        $offset = (int) ($data['offset'] ?? 0);
        $order  = $data['order'] ?? 'desc';

        $ctas = $query->orderBy('start_time', $order)
            ->offset($offset)
            ->limit($limit)
            ->get();

        return response()->json([
            'success' => true,
            'total'   => (int) Cta::count(),
            'limit'   => $limit,
            'offset'  => $offset,
            'ctas'    => $ctas,
        ]);
    }

    /**
     * GET /api/bot/ctas/pending-payment
     *
     * CTAs cuya hora de fin ya pasó y aún no han sido pagadas.
     * Ordenadas por más antiguas primero (urgencia de pago).
     */
    public function pendingPayment(): JsonResponse
    {
        $ctas = Cta::with('composition:id,name')
            ->withCount([
                'participants as confirmed_count' => fn($q) => $q->where('status', 'confirmed'),
            ])
            ->where('status', 'scheduled')
            ->where('paid', false)
            ->where('end_time', '<', now())
            ->orderBy('start_time', 'asc')
            ->limit(50)
            ->get();

        return response()->json([
            'success' => true,
            'total'   => $ctas->count(),
            'ctas'    => $ctas,
        ]);
    }

    /** POST /api/bot/ctas/{id}/voice-time */
    public function addVoiceTime(int $id, Request $request): JsonResponse
    {
        $data = $request->validate([
            'discord_user_id' => 'required|string',
            'seconds'         => 'required|integer|min:1',
        ]);

        $participant = \App\Models\CtaParticipant::where('cta_id', $id)
            ->where('discord_user_id', $data['discord_user_id'])
            ->first();

        if ($participant) {
            $participant->increment('voice_seconds', $data['seconds']);
            return response()->json(['success' => true]);
        }

        return response()->json(['success' => false, 'reason' => 'Participante no encontrado.'], 200);
    }

    public function updateAnnounceTime(int $id, Request $request): JsonResponse
    {
        $data = $request->validate(['announce_at' => 'required|date']);
        $cta = Cta::find($id);

        if (!$cta) return response()->json(['success' => false, 'reason' => 'CTA no encontrada.'], 200);

        $cta->update([
            'announce_at' => $data['announce_at'],
            'announced' => false, // Aseguramos que el loop lo detecte
        ]);

        return response()->json(['success' => true]);
    }

    /**
     * GET /api/bot/ctas/voice-channels
     *
     * Devuelve TODAS las CTAs que tienen un canal de voz asociado,
     * sin importar su status ni fecha. Usado por empty_channel_cleanup_loop.
     */
    public function voiceChannels(): JsonResponse
    {
        $ctas = Cta::whereNotNull('discord_voice_channel_id')
            ->orderBy('start_time')
            ->get([
                'id',
                'title',
                'status',
                'start_time',
                'end_time',
                'discord_voice_channel_id',
            ]);

        return response()->json([
            'success' => true,
            'ctas'    => $ctas,
        ]);
    }

    /**
     * POST /api/bot/ctas/{id}/clear-voice-channel
     *
     * Limpia el discord_voice_channel_id (tras borrar el canal en Discord).
     */
    public function clearVoiceChannel(int $id): JsonResponse
    {
        $cta = Cta::find($id);
        if (!$cta) {
            return response()->json(['success' => false, 'reason' => 'CTA no encontrada.'], 200);
        }

        $cta->update(['discord_voice_channel_id' => null]);
        return response()->json(['success' => true]);
    }
}
