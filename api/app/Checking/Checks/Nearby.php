<?php

namespace App\Checking\Checks;

use App\Checking\Check;
use App\Checking\Proof;
use App\Checking\Spotted;

/** What stands beside the shop. People look for a laundry by its neighbour, so "next to" where it is "opposite" sends them across the road. */
final class Nearby implements Check
{
    /** Places nobody mentions unless they are there. */
    private const string LANDMARKS = '(?:(?:wet|night|morning|fish|central|town) )?market(?! (?:nights?|days?))|(?:super|hyper|mini)[\s-]?market|post office|(?:bus|train|railway) (?:station|stop|terminal)'
        .'|taxi stand|(?:fire|police|petrol|gas) station|food court|hawker (?:cent(?:re|er)|stalls?)|(?:football|hockey|rugby|playing) (?:field|pitch|ground)|stadium'
        .'|(?:public |town |school )?library|shopping (?:mall|cent(?:re|er)|complex)|mall|convenience store|hardware (?:store|shop)|roundabout|traffic lights?'
        .'|cinema|museum|(?:town|community) (?:hall|cent(?:re|er))|playground';

    /** Places that also come up when they are far away: "school shoes", "after the gym". They count only when the page puts the shop beside them. */
    private const string PLACES = '(?:(?:primary|secondary|high|language|religious|driving) )?school|kindergarten|(?:(?:dental|eye|animal) )?clinic|hospital|pharmacy|bank|park|mosque|temple|church|surau'
        .'|hotel|hostel|restaurants?|caf[eé]s?|coffee ?shops?|kopitiam|bakery|barber|hair salon|gym|college|university|campus|river|beach|jetty|bridge|highway|main road';

    private const array SIDES = [
        'opposite' => 'opposite|across (?:the (?:road|street) )?from|facing',
        'beside' => 'next (?:door )?to|beside|alongside|adjacent to',
        'behind' => 'behind|at the back of',
        'in front' => 'in front of',
        'corner' => '(?:on|at) the corner (?:by|of|near|with|at)',
        'near' => 'near|close to|(?:by|past)(?= (?:the|an?) )|(?:around|round) the corner from|(?:a|one|two|five)[\s-](?:\w+[\s-])?(?:minute|walk|steps?)(?: walk)? from|(?:steps|metres|minutes) (?:away )?from',
    ];

    /** What may be said for each side without being wrong. */
    private const array FINE = [
        'opposite' => ['opposite', 'in front', 'near'],
        'beside' => ['beside', 'near', 'corner'],
        'behind' => ['behind', 'near'],
        'corner' => ['corner', 'near', 'beside'],
    ];

    public function look(Proof $proof): iterable
    {
        $sheet = $proof->sheet;
        $places = self::LANDMARKS.'|'.self::PLACES;
        $sides = implode('|', self::SIDES);
        $side = $this->side($sheet->nearby);

        foreach ($proof->find("/\\b(?:{$sides}) (?:(?:the|an?|our|your|this) )?(?:(?!(?:and|or|to|then)\\b)[\\w’'-]+ ){0,2}?(?:{$places})\\b/iu") as [$field, $text, $said, $at]) {
            $place = preg_match("/(?:{$places})$/iu", $said, $match) === 1 ? $match[0] : $said;
            if (! $this->isKnown($place, "{$sheet->nearby} {$sheet->more}")
                || $side !== null && $this->isKnown($place, $sheet->nearby) && ! in_array($this->side($said), self::FINE[$side] ?? [], true)) {
                yield Spotted::mistake($field, $text, $at, $said, "The page says “{$said}”. The fact sheet says: {$sheet->nearby}.", $sheet->nearby);
            }
        }

        // "The clinic next door", "a café across the road".
        foreach ($proof->find("/\\b(?:{$places}) (?:(?:is |right |just )*)(?:next door|across the (?:road|street)|opposite|down the (?:road|street)|(?:around|round) the corner|nearby)\\b/iu") as [$field, $text, $said, $at]) {
            $place = preg_match("/^(?:{$places})/iu", $said, $match) === 1 ? $match[0] : $said;
            $wrongSide = $this->isKnown($place, $sheet->nearby)
                && ($side === 'opposite' && stripos($said, 'next door') !== false || $side === 'beside' && preg_match('/across|opposite/i', $said) === 1);
            if ($wrongSide || ! $this->isKnown($place, "{$sheet->nearby} {$sheet->more}")) {
                yield Spotted::mistake($field, $text, $at, $said, "The page says “{$said}”. The fact sheet says: {$sheet->nearby}.");
            }
        }

        foreach ($proof->find('/\b(?:'.self::LANDMARKS.')\b/iu') as [$field, $text, $said, $at]) {
            if (! $this->isKnown($said, "{$sheet->nearby} {$sheet->more}")) {
                yield Spotted::mistake($field, $text, $at, $said, "The page mentions “{$said}”. The fact sheet only knows this: {$sheet->nearby}.");
            }
        }
    }

    private function side(string $phrase): ?string
    {
        return array_find_key(self::SIDES, fn (string $words) => preg_match("/^(?:{$words})\\b/i", $phrase) === 1);
    }

    /** "The market" is the wet market, but "the night market" isn't. */
    private function isKnown(string $place, string $from): bool
    {
        return array_all(preg_split('/[\s-]+/', $place) ?: [], fn (string $word) => preg_match('/\b'.preg_quote($word, '/').'/iu', $from) === 1);
    }
}
