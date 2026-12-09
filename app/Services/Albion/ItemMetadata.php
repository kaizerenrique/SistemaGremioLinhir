<?php

namespace App\Services\Albion;

/**
 * Metadatos derivables del uniqueName de un ítem de Albion.
 *
 * Se usan cuando la API de ítems no está disponible, para que el catálogo
 * nunca quede con tier o tipo vacíos.
 */
class ItemMetadata
{
    public static function tier(string $uniqueName): ?int
    {
        return preg_match('/^T(\d+)/', $uniqueName, $matches)
            ? (int) $matches[1]
            : null;
    }

    public static function enchantment(string $uniqueName): int
    {
        return preg_match('/@(\d+)$/', $uniqueName, $matches)
            ? (int) $matches[1]
            : 0;
    }

    public static function itemType(string $uniqueName): ?string
    {
        return match (true) {
            str_contains($uniqueName, '_HEAD_') => 'Head',
            str_contains($uniqueName, '_ARMOR_') => 'Armor',
            str_contains($uniqueName, '_SHOES_') => 'Shoes',
            str_contains($uniqueName, '_CAPE') => 'Cape',
            str_contains($uniqueName, '_BAG') => 'Bag',
            str_contains($uniqueName, '_MOUNT_') => 'Mount',
            str_contains($uniqueName, 'POTION') => 'Potion',
            str_contains($uniqueName, '_MEAL_') => 'Food',
            str_contains($uniqueName, '2H_') => 'MainHand',
            str_contains($uniqueName, '_MAIN_') => 'MainHand',
            str_contains($uniqueName, '_OFF_') => 'OffHand',
            default => null,
        };
    }
}
