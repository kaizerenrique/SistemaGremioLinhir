<?php

namespace App\Jobs;

use App\Models\GuildEvent;
use App\Services\Discord\NotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class SendSecretSantaMessages implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 900;

    public int $tries = 2;

    public int $backoff = 30;

    public int $uniqueFor = 3600;

    public function __construct(public int $eventId) {}

    public function uniqueId(): string
    {
        return (string) $this->eventId;
    }

    public function handle(NotificationService $discord): void
    {
        $event = GuildEvent::with('participants')->find($this->eventId);
        if (! $event || $event->status !== 'sending') {
            return;
        }

        foreach ($event->participants->where('delivery_status', '!=', 'sent') as $participant) {
            $messageParts = ['🎄 ¡Amigo secreto!'];
            if (filled($event->description)) {
                $messageParts[] = trim($event->description);
            }
            $messageParts[] = "Tu amigo secreto es **{$participant->recipient_name}**.";
            $message = implode("\n\n", $messageParts);
            $cofferImagePath = $participant->location_image_path ?? $event->location_image_path;
            $sent = $cofferImagePath !== null && $discord->sendDirectMessage(
                $participant->participant_discord_user_id,
                $message,
                true,
                Storage::disk('local')->path($cofferImagePath)
            );

            $participant->update([
                'delivery_status' => $sent ? 'sent' : 'failed',
                'delivered_at' => $sent ? now() : null,
            ]);

            usleep(1_200_000);
        }

        $event->refresh();
        $sentCount = $event->participants()->where('delivery_status', 'sent')->count();
        $failedCount = $event->participants()->where('delivery_status', 'failed')->count();

        $event->update([
            'status' => $failedCount === 0 ? 'completed' : 'completed_with_errors',
            'admin_notification_status' => 'sending',
            'completed_at' => now(),
        ]);

        $summary = "🎄 Evento finalizado: **{$event->name}**\n"
            ."Mensajes entregados: {$sentCount}\n"
            ."Mensajes fallidos: {$failedCount}\n"
            .'El detalle de asignaciones está disponible en el módulo de eventos de la web.';

        $adminNotified = $event->admin_discord_user_id
            ? $discord->sendDirectMessage($event->admin_discord_user_id, $summary, true)
            : false;

        $event->update([
            'admin_notification_status' => $adminNotified ? 'sent' : 'failed',
            'admin_notified_at' => $adminNotified ? now() : null,
        ]);

        Log::info('Secret Santa event message delivery finished.', [
            'event_id' => $event->id,
            'delivered' => $sentCount,
            'failed' => $failedCount,
            'admin_notified' => $adminNotified,
        ]);
    }

    public function failed(?Throwable $exception): void
    {
        $event = GuildEvent::find($this->eventId);
        if (! $event || ($event->status !== 'sending' && $event->admin_notification_status !== 'sending')) {
            return;
        }

        if ($event->status === 'sending') {
            $event->participants()->where('delivery_status', '!=', 'sent')->update([
                'delivery_status' => 'failed',
                'delivered_at' => null,
            ]);
        }

        $event->refresh();
        $sentCount = $event->participants()->where('delivery_status', 'sent')->count();
        $failedCount = $event->participants()->where('delivery_status', 'failed')->count();
        $event->update([
            'status' => $failedCount === 0 ? 'completed' : 'completed_with_errors',
            'admin_notification_status' => 'sending',
            'completed_at' => now(),
        ]);

        $summary = "🎄 Evento finalizado con una interrupción: **{$event->name}**\n"
            ."Mensajes entregados: {$sentCount}\n"
            ."Mensajes fallidos: {$failedCount}\n"
            .'El detalle está disponible en el módulo de eventos de la web.';
        $adminNotified = $event->admin_discord_user_id
            ? app(NotificationService::class)->sendDirectMessage($event->admin_discord_user_id, $summary, true)
            : false;

        $event->update([
            'admin_notification_status' => $adminNotified ? 'sent' : 'failed',
            'admin_notified_at' => $adminNotified ? now() : null,
        ]);

        Log::error('Secret Santa event delivery job exhausted its retries.', [
            'event_id' => $event->id,
            'delivered' => $sentCount,
            'failed' => $failedCount,
            'admin_notified' => $adminNotified,
            'error' => $exception?->getMessage(),
        ]);
    }
}
