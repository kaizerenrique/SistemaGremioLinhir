<?php

namespace Tests\Unit;

use App\Services\Guild\SecretSantaAssignmentService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class SecretSantaAssignmentServiceTest extends TestCase
{
    public function test_assignments_are_one_to_one_and_have_no_self_matches(): void
    {
        $participants = [];
        for ($id = 1; $id <= 8; $id++) {
            $participants[] = [
                'id' => $id,
                'Name' => "Member {$id}",
                'discord_user_id' => (string) (1000 + $id),
            ];
        }

        $assignments = (new SecretSantaAssignmentService)->generate($participants);

        self::assertCount(count($participants), $assignments);
        self::assertSame(
            range(1, count($participants)),
            collect($assignments)->pluck('personaje_id')->sort()->values()->all()
        );
        self::assertSame(
            range(1, count($participants)),
            collect($assignments)->pluck('recipient_personaje_id')->sort()->values()->all()
        );
        self::assertCount(
            count($participants),
            array_unique(array_column($assignments, 'recipient_discord_user_id'))
        );
        self::assertCount(
            count($participants),
            array_unique(array_column($assignments, 'recipient_name'))
        );
        foreach ($assignments as $assignment) {
            self::assertNotSame($assignment['personaje_id'], $assignment['recipient_personaje_id']);
            self::assertNotSame(
                $assignment['participant_discord_user_id'],
                $assignment['recipient_discord_user_id']
            );
        }
    }

    public function test_it_rejects_too_few_participants_and_duplicate_discord_accounts(): void
    {
        $service = new SecretSantaAssignmentService;
        $participant = ['id' => 1, 'Name' => 'Member', 'discord_user_id' => '1001'];

        try {
            $service->generate([$participant]);
            self::fail('Expected too few participants to be rejected.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }

        try {
            $service->generate([
                $participant,
                ['id' => 2, 'Name' => 'Second member', 'discord_user_id' => '1001'],
            ]);
            self::fail('Expected duplicate Discord accounts to be rejected.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }
    }

    public function test_it_rejects_duplicate_character_names_ignoring_case_and_whitespace(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new SecretSantaAssignmentService)->generate([
            ['id' => 1, 'Name' => 'Ana', 'discord_user_id' => '1001'],
            ['id' => 2, 'Name' => '  aNA  ', 'discord_user_id' => '1002'],
        ]);
    }

    public function test_it_rejects_the_same_registered_character_under_different_discord_accounts(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new SecretSantaAssignmentService)->generate([
            ['id' => 1, 'personaje_id' => 15, 'Name' => 'Ana', 'discord_user_id' => '1001'],
            ['id' => 2, 'personaje_id' => 15, 'Name' => 'Ana Alt', 'discord_user_id' => '1002'],
        ]);
    }
}
