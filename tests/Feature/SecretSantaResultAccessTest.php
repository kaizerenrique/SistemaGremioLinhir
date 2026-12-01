<?php

namespace Tests\Feature;

use App\Models\GuildEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SecretSantaResultAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_link_shows_only_its_participant_result_and_coffer_image(): void
    {
        Storage::fake('local');
        $anaImagePath = UploadedFile::fake()->image('ana-coffer.png')->store('secret-santa/coffers', 'local');
        $brunoImagePath = UploadedFile::fake()->image('bruno-coffer.png')->store('secret-santa/coffers', 'local');
        $event = GuildEvent::create([
            'name' => 'Evento de prueba',
            'description' => 'Instrucciones privadas del evento.',
            'status' => 'completed_with_errors',
        ]);
        $anaToken = str_repeat('a', 64);
        $brunoToken = str_repeat('b', 64);
        $ana = $event->participants()->create([
            'participant_name' => 'Ana',
            'recipient_name' => 'Amigo de Ana',
            'participant_discord_user_id' => 'discord-ana',
            'recipient_discord_user_id' => 'discord-friend-ana',
            'location_image_path' => $anaImagePath,
            'share_token' => $anaToken,
            'share_token_hash' => hash('sha256', $anaToken),
            'delivery_status' => 'failed',
        ]);
        $event->participants()->create([
            'participant_name' => 'Bruno',
            'recipient_name' => 'Amigo de Bruno',
            'participant_discord_user_id' => 'discord-bruno',
            'recipient_discord_user_id' => 'discord-friend-bruno',
            'location_image_path' => $brunoImagePath,
            'share_token' => $brunoToken,
            'share_token_hash' => hash('sha256', $brunoToken),
            'delivery_status' => 'sent',
        ]);

        self::assertNotSame(
            $anaToken,
            DB::table('guild_event_participants')->where('id', $ana->id)->value('share_token')
        );

        $response = $this->get(route('events.secret-santa.result', ['token' => $anaToken]));

        $response->assertOk()
            ->assertSee('Instrucciones privadas del evento.')
            ->assertSee('Amigo de Ana')
            ->assertDontSee('Amigo de Bruno')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive, nosnippet')
            ->assertHeader('Referrer-Policy', 'no-referrer');

        $this->get(route('events.secret-santa.image', ['token' => $anaToken]))->assertOk();
        $this->get(route('events.secret-santa.result', ['token' => str_repeat('z', 64)]))->assertNotFound();
    }

    public function test_private_result_link_is_not_available_before_delivery_finishes(): void
    {
        $event = GuildEvent::create([
            'name' => 'Evento aún en envío',
            'status' => 'sending',
        ]);
        $token = str_repeat('c', 64);
        $event->participants()->create([
            'participant_name' => 'Ana',
            'recipient_name' => 'Bruno',
            'participant_discord_user_id' => 'discord-ana',
            'recipient_discord_user_id' => 'discord-bruno',
            'share_token' => $token,
            'share_token_hash' => hash('sha256', $token),
        ]);

        $this->get(route('events.secret-santa.result', ['token' => $token]))->assertNotFound();
    }
}
