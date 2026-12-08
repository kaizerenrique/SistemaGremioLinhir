<?php

namespace Tests\Unit;

use App\Models\Composition;
use App\Models\CompositionWeapon;
use App\Models\Cta;
use App\Services\Guild\CtaEmbedBuilder;
use Tests\TestCase;

class CtaEmbedBuilderTest extends TestCase
{
    public function test_embed_includes_all_composition_roles_across_discord_fields(): void
    {
        $weapons = collect();

        for ($index = 1; $index <= 30; $index++) {
            $weapon = new CompositionWeapon([
                'weapon_name' => sprintf('Role %02d - %s', $index, str_repeat('x', 28)),
                'weapon_icon' => '⚔️',
            ]);
            $weapon->id = $index;
            $weapons->push($weapon);
        }

        $composition = new Composition(['name' => 'Test composition']);
        $composition->setRelation('weapons', $weapons);

        $cta = new Cta([
            'title' => 'Test CTA',
            'location' => 'Test location',
            'start_time' => now(),
            'end_time' => now()->addHour(),
            'reminder_minutes' => 10,
            'status' => 'scheduled',
        ]);
        $cta->setRelation('composition', $composition);
        $cta->setRelation('participants', collect());

        $embed = CtaEmbedBuilder::buildEmbed($cta);
        $weaponFields = array_values(array_filter(
            $embed['fields'],
            fn (array $field): bool => str_contains($field['name'], 'Armas y asignación'),
        ));
        $allWeaponText = implode("\n", array_column($weaponFields, 'value'));

        self::assertGreaterThan(1, count($weaponFields));
        self::assertLessThanOrEqual(25, count($embed['fields']));
        self::assertStringNotContainsString('y **', $allWeaponText);

        foreach (range(1, 30) as $index) {
            self::assertStringContainsString(sprintf('Role %02d - ', $index), $allWeaponText);
        }

        $embedCharacters = mb_strlen($embed['title'])
            + mb_strlen($embed['description'])
            + mb_strlen($embed['footer']['text']);

        foreach ($embed['fields'] as $field) {
            $embedCharacters += mb_strlen($field['name']) + mb_strlen($field['value']);
        }

        self::assertLessThanOrEqual(6000, $embedCharacters);

        foreach ($weaponFields as $field) {
            self::assertLessThanOrEqual(1024, mb_strlen($field['value']));
        }
    }
}
