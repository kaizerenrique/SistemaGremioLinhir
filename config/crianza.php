<?php

return [
    // Parámetros tomados de "Calculadora de Crianza V2.1" (Dave Okey).
    'plots' => [
        'min' => 1,
        'max' => 16,
    ],

    // 9 animales por parcela.
    'slots_per_plot' => 9,

    // Unidades de comida por animal y día (9 * 9 = 81 por parcela).
    'food_per_animal' => 9,

    // Nutrición por animal usada para calcular la tarifa de estación.
    'station_fee_unit' => 81,

    'station_fee' => 0,

    'tax' => [
        'standard' => 0.08,
        'premium' => 0.04,
        'sell_order' => 0.025,
    ],

    // Unidades de carne al descuartizar un adulto.
    'meat' => [
        'base' => 18,
        'multiplier' => 1.152,
        'city_multiplier' => 1.218,
    ],

    // Unidades de producto por animal (huevos / leche).
    'product' => [
        'base' => 18,
        'city_bonus' => 20,
    ],

    'animals' => [
        'chicken' => [
            'name' => 'Gallina',
            'tier' => 3,
            'baby' => 'T3_FARM_CHICKEN_BABY',
            'grown' => 'T3_FARM_CHICKEN_GROWN',
            'food' => 'T3_WHEAT',
            'meat' => 'T3_MEAT',
            'product' => 'T3_EGG',
            'offspring' => 60.0,
            'focus_offspring' => 140.0,
        ],
        'goat' => [
            'name' => 'Cabra',
            'tier' => 4,
            'baby' => 'T4_FARM_GOAT_BABY',
            'grown' => 'T4_FARM_GOAT_GROWN',
            'food' => 'T4_TURNIP',
            'meat' => 'T4_MEAT',
            'product' => 'T4_MILK',
            'offspring' => 73.33,
            'focus_offspring' => 126.66,
        ],
        'goose' => [
            'name' => 'Ganso',
            'tier' => 5,
            'baby' => 'T5_FARM_GOOSE_BABY',
            'grown' => 'T5_FARM_GOOSE_GROWN',
            'food' => 'T5_CABBAGE',
            'meat' => 'T5_MEAT',
            'product' => 'T5_EGG',
            'offspring' => 80.0,
            'focus_offspring' => 120.0,
        ],
        'sheep' => [
            'name' => 'Carnero',
            'tier' => 6,
            'baby' => 'T6_FARM_SHEEP_BABY',
            'grown' => 'T6_FARM_SHEEP_GROWN',
            'food' => 'T6_POTATO',
            'meat' => 'T6_MEAT',
            'product' => 'T6_MILK',
            'offspring' => 86.67,
            'focus_offspring' => 113.34,
        ],
        'pig' => [
            'name' => 'Cerdo',
            'tier' => 7,
            'baby' => 'T7_FARM_PIG_BABY',
            'grown' => 'T7_FARM_PIG_GROWN',
            'food' => 'T7_CORN',
            'meat' => 'T7_MEAT',
            'product' => null,
            'offspring' => 91.11,
            'focus_offspring' => 108.89,
        ],
        'cow' => [
            'name' => 'Vaca',
            'tier' => 8,
            'baby' => 'T8_FARM_COW_BABY',
            'grown' => 'T8_FARM_COW_GROWN',
            'food' => 'T8_PUMPKIN',
            'meat' => 'T8_MEAT',
            'product' => 'T8_MILK',
            'offspring' => 93.33,
            'focus_offspring' => 106.66,
        ],
    ],

    // Nombres de los animales; el resto de ítems (comida, carne y productos)
    // ya están localizados en config/cooking.php.
    'items' => [
        'T3_FARM_CHICKEN_BABY' => 'Cría de gallina',
        'T3_FARM_CHICKEN_GROWN' => 'Gallina',
        'T4_FARM_GOAT_BABY' => 'Cría de cabra',
        'T4_FARM_GOAT_GROWN' => 'Cabra',
        'T5_FARM_GOOSE_BABY' => 'Cría de ganso',
        'T5_FARM_GOOSE_GROWN' => 'Ganso',
        'T6_FARM_SHEEP_BABY' => 'Cría de carnero',
        'T6_FARM_SHEEP_GROWN' => 'Carnero',
        'T7_FARM_PIG_BABY' => 'Lechón',
        'T7_FARM_PIG_GROWN' => 'Cerdo',
        'T8_FARM_COW_BABY' => 'Ternero',
        'T8_FARM_COW_GROWN' => 'Vaca',
    ],
];
