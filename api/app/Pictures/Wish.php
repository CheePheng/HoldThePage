<?php

namespace App\Pictures;

/** What the image model is asked for. Another try gets another place, so it isn't the same picture again. */
final class Wish
{
    private const array PLACES = [
        'sitting in a white laundry basket',
        'sitting on a stack of folded white towels',
        'sitting on top of a white washing machine',
        'wrapped in a white towel up to the neck',
        'sitting next to a pile of odd socks',
        'sitting on an ironing board',
    ];

    private const array WALLS = ['sky blue', 'warm yellow', 'coral red', 'mint green', 'soft pink'];

    public static function forShop(int $shopId, Coat $coat, int $try): string
    {
        $cat = preg_match('/\bcat\b/', $coat->value) === 1 ? $coat->value : "{$coat->value} cat";
        $place = self::PLACES[($shopId + $try - 1) % count(self::PLACES)];
        // 5 walls and 6 places: thirty shops in a row all look different.
        $wall = self::wallOf($shopId);

        return "Studio photo of {$cat} with slightly damp fur, {$place}, looking at the camera, unimpressed. "
            ."Plain {$wall} background. Soft daylight, sharp focus on the face. One cat only, no people, no text.";
    }

    /** The colour behind the cat. The website uses it, too. */
    public static function wallOf(int $shopId): string
    {
        return self::WALLS[$shopId % count(self::WALLS)];
    }
}
