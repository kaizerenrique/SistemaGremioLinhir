<?php

namespace App\Services\Guild;

use InvalidArgumentException;

class SecretSantaAssignmentService
{
    /**
     * Create a random one-to-one assignment with no participant assigned to themselves.
     *
     * @param  array<int, array{id: int|string, Name: string, discord_user_id: string, personaje_id?: int|null}>  $participants
     * @return array<int, array{personaje_id: int|null, recipient_personaje_id: int|null, participant_name: string, recipient_name: string, participant_discord_user_id: string, recipient_discord_user_id: string, delivery_status: string}>
     */
    public function generate(array $participants): array
    {
        if (count($participants) < 2) {
            throw new InvalidArgumentException('Se necesitan al menos dos participantes.');
        }

        $discordIds = array_column($participants, 'discord_user_id');
        if (count(array_unique($discordIds)) !== count($participants)) {
            throw new InvalidArgumentException('Cada participante debe tener un Discord diferente.');
        }

        $normalizedNames = array_map(
            fn (array $participant): string => mb_strtolower(
                preg_replace('/\s+/u', ' ', trim($participant['Name'])) ?? trim($participant['Name'])
            ),
            $participants
        );
        if (count(array_unique($normalizedNames)) !== count($participants)) {
            throw new InvalidArgumentException('Cada participante debe tener un nombre de personaje diferente.');
        }

        $characterIds = array_values(array_filter(
            array_column($participants, 'personaje_id'),
            fn (int|string|null $id): bool => $id !== null
        ));
        if (count(array_unique($characterIds)) !== count($characterIds)) {
            throw new InvalidArgumentException('Cada participante debe corresponder a un personaje diferente.');
        }

        $recipients = array_values($participants);

        // Sattolo's shuffle produces a single cycle, so no participant maps to themselves.
        for ($index = count($recipients) - 1; $index > 0; $index--) {
            $swapIndex = random_int(0, $index - 1);
            [$recipients[$index], $recipients[$swapIndex]] = [$recipients[$swapIndex], $recipients[$index]];
        }

        $assignments = [];
        foreach (array_values($participants) as $index => $participant) {
            $recipient = $recipients[$index];
            if ($participant['discord_user_id'] === $recipient['discord_user_id']) {
                throw new InvalidArgumentException('No se pudo generar un sorteo válido.');
            }

            $assignments[] = [
                'personaje_id' => array_key_exists('personaje_id', $participant)
                    ? $participant['personaje_id']
                    : $participant['id'],
                'recipient_personaje_id' => array_key_exists('personaje_id', $recipient)
                    ? $recipient['personaje_id']
                    : $recipient['id'],
                'participant_name' => $participant['Name'],
                'recipient_name' => $recipient['Name'],
                'participant_discord_user_id' => $participant['discord_user_id'],
                'recipient_discord_user_id' => $recipient['discord_user_id'],
                'delivery_status' => 'pending',
            ];
        }

        return $assignments;
    }
}
