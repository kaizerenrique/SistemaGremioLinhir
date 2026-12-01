<?php

namespace App\Http\Controllers;

use App\Models\GuildEventParticipant;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

class SecretSantaResultController extends Controller
{
    public function show(string $token): Response
    {
        $participant = $this->participantForToken($token);
        $imagePath = $participant->location_image_path ?? $participant->event->location_image_path;
        abort_unless(is_string($imagePath) && Storage::disk('local')->exists($imagePath), 404);

        return response()
            ->view('paginas.secret-santa-result', [
                'event' => $participant->event,
                'participant' => $participant,
            ])
            ->withHeaders($this->privateHeaders());
    }

    public function image(string $token)
    {
        $participant = $this->participantForToken($token);
        $imagePath = $participant->location_image_path ?? $participant->event->location_image_path;

        abort_unless(is_string($imagePath) && Storage::disk('local')->exists($imagePath), 404);

        return response()->file(
            Storage::disk('local')->path($imagePath),
            $this->privateHeaders()
        );
    }

    private function participantForToken(string $token): GuildEventParticipant
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{64}$/', $token) === 1, 404);

        $participant = GuildEventParticipant::with('event')
            ->where('share_token_hash', hash('sha256', $token))
            ->firstOrFail();

        abort_unless(
            in_array($participant->event->status, ['completed', 'completed_with_errors'], true),
            404
        );

        return $participant;
    }

    private function privateHeaders(): array
    {
        return [
            'Cache-Control' => 'private, no-store, max-age=0, must-revalidate',
            'Pragma' => 'no-cache',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive, nosnippet',
            'X-Content-Type-Options' => 'nosniff',
        ];
    }
}
