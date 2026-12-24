<?php

namespace App\Checking\Checks;

use App\Checking\Check;
use App\Checking\Proof;
use App\Checking\Spotted;

/** Places and brands the AI knows from somewhere else ("near the mall"). Only names from the fact sheet may appear. */
final class Names implements Check
{
    private const string FINE = 'Johor Malaysia Malaysian Jalan Wi-Fi WiFi RM FAQ OK DIY Monday Tuesday Wednesday Thursday Friday Saturday Sunday '
        .'Mondays Tuesdays Wednesdays Thursdays Fridays Saturdays Sundays Ringgit English Malay I Ms Mr Q A T-shirt T-shirts';

    /** Places a page of another shop would be about. These are looked for in titles and headings as well. */
    private const string TOWNS = '/\b(?:Johor Bahru|JB|Skudai|Masai|Pasir Gudang|Kulai|Senai|Pontian|Batu Pahat|Muar|Kluang|Segamat|Kota Tinggi|Mersing|Tangkak|Yong Peng|Ayer Hitam|Simpang Renggam'
        .'|Labis|Bekok|Parit Raja|Gelang Patah|Ulu Tiram|Pagoh|Paloh|Iskandar Puteri|Desaru|Pengerang|Kuala Lumpur|Singapore|Melaka|Malacca|Penang|Selangor)\b/u';

    public function look(Proof $proof): iterable
    {
        $sheet = $proof->sheet;
        $known = [];
        preg_match_all('/[\p{L}\d’\'-]+/u', $sheet->toText().' '.$sheet->brand.' '.self::FINE.($sheet->town === 'Johor Bahru' ? ' JB' : ''), $words);
        foreach ($words[0] as $word) {
            $known[mb_strtolower($word)] = true;
        }

        foreach ($proof->find(self::TOWNS) as [$field, $text, $town, $at]) {
            if (array_any(explode(' ', $town), fn (string $word) => ! isset($known[mb_strtolower($word)]))) {
                yield Spotted::mistake($field, $text, $at, $town, "The page names {$town}. The shop is in {$sheet->town}.", $sheet->town);
            }
        }

        // Headings and titles capitalise ordinary words, and so does a sentence after a colon, so only running text is read.
        foreach ($proof->copy->fields() as $field => $text) {
            if ($field !== 'intro' && $field !== 'description' && preg_match('/\.(?:body|answer)$/', $field) !== 1) {
                continue;
            }
            // Capitalised words in the middle of a sentence.
            preg_match_all('/(?<=[\p{Ll}\d,;’\')] )\p{Lu}[\p{L}’\'-]*(?: (?:\p{Lu}[\p{L}’\'-]*|of|the|\d+)(?= \p{Lu}|\b))*/u', $text, $names, PREG_OFFSET_CAPTURE);
            foreach ($names[0] as [$name, $at]) {
                $unknown = array_filter(preg_split('/\s+/', $name) ?: [], fn (string $word) => preg_match('/^\p{Lu}/u', $word) === 1
                    && ! isset($known[mb_strtolower($word)]) && ! isset($known[mb_strtolower((string) preg_replace('/[’\']s$/u', '', $word))]));
                if ($unknown !== []) {
                    yield Spotted::mistake($field, $text, $at, $name, "The page names “{$name}”, which isn’t on the fact sheet.");
                }
            }
        }
    }
}
