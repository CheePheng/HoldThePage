<?php

namespace App\Checking;

use App\Models\Page;
use App\Writing\FactSheet;
use Illuminate\Database\ConnectionInterface;

/**
 * Finds pages that say the same thing with other names in it.
 *
 * Comparing every page with every other page takes forever once there are thousands. So each page gets a short fingerprint
 * (MinHash, in 16 bands), pages that read alike share a band, and an index finds those. Only they are compared word by word.
 */
final readonly class Lookalikes
{
    private const int BANDS = 16;

    private const int ROWS = 3;

    /** The largest prime below 2³². */
    private const int PRIME = 4294967291;

    public function __construct(private ConnectionInterface $db) {}

    /** @return array{pageId: int, name: string, alike: float}|null the page most like this one */
    public function closest(Proof $proof): ?array
    {
        $words = $this->shingles($proof);
        $bands = $this->bands($words);

        $candidates = $this->db->table('fingerprints')
            ->where('page_id', '!=', $proof->pageId)
            ->where(function ($query) use ($bands): void {
                foreach ($bands as $band => $hash) {
                    $query->orWhere(fn ($one) => $one->where('band', $band)->where('hash', $hash));
                }
            })
            ->groupBy('page_id')->orderByRaw('count(*) desc')->limit(5)->pluck('page_id');

        $closest = null;
        $pages = Page::query()->with(['latestDraft', 'shop' => ['client', 'washers', 'services']])->findMany($candidates);
        foreach ($pages as $page) {
            if ($page->latestDraft === null) {
                continue;
            }
            $others = $this->shingles(new Proof($page->latestDraft->pageCopy(), FactSheet::of($page->shop)));
            $alike = self::alike($words, $others);
            if ($closest === null || $alike > $closest['alike']) {
                $closest = ['pageId' => $page->id, 'name' => $page->shop->name, 'alike' => $alike];
            }
        }

        return $closest;
    }

    public function remember(Proof $proof): void
    {
        $rows = [];
        foreach ($this->bands($this->shingles($proof)) as $band => $hash) {
            $rows[] = ['page_id' => $proof->pageId, 'band' => $band, 'hash' => $hash];
        }
        $this->db->table('fingerprints')->upsert($rows, ['page_id', 'band'], ['hash']);
    }

    /**
     * @param  array<int, true>  $a
     * @param  array<int, true>  $b
     */
    public static function alike(array $a, array $b): float
    {
        $both = count(array_intersect_key($a, $b));

        return $both === 0 ? 0.0 : $both / (count($a) + count($b) - $both);
    }

    /**
     * Every three words in a row, with the shop's own facts blanked out: only then do two pages that differ in nothing but
     * the town look the same.
     *
     * @return array<int, true>
     */
    public function shingles(Proof $proof): array
    {
        $sheet = $proof->sheet;
        $names = [$sheet->name, $sheet->street, $sheet->town, $sheet->nearby, $sheet->catName, $sheet->catCoat, $sheet->brand];
        $text = mb_strtolower(implode(' . ', $proof->copy->fields()));
        $text = str_replace(array_map(mb_strtolower(...), $names), ' * ', $text);
        $text = (string) preg_replace('/\d+(?:[.,:]\d+)?/', ' * ', $text);
        preg_match_all('/\*|[\p{L}’\'-]+/u', $text, $words);

        $shingles = [];
        for ($i = 0, $last = count($words[0]) - 2; $i < $last; $i++) {
            $shingles[crc32($words[0][$i].' '.$words[0][$i + 1].' '.$words[0][$i + 2])] = true;
        }

        return $shingles;
    }

    /**
     * @param  array<int, true>  $shingles
     * @return array<int, string> the hash of each band
     */
    private function bands(array $shingles): array
    {
        $pairs = [];
        foreach ($shingles as $shingle => $_) {
            $pairs[] = [$shingle, crc32((string) $shingle)];
        }

        $bands = [];
        for ($band = 0; $band < self::BANDS; $band++) {
            $smallest = array_fill(0, self::ROWS, PHP_INT_MAX);
            foreach ($pairs as [$a, $b]) {
                for ($row = 0; $row < self::ROWS; $row++) {
                    // Two hashes per shingle give as many as we need: a + n × b.
                    $hash = ($a + ($band * self::ROWS + $row) * $b) % self::PRIME;
                    if ($hash < $smallest[$row]) {
                        $smallest[$row] = $hash;
                    }
                }
            }
            $bands[$band] = substr(hash('xxh3', implode('.', $smallest)), 0, 16);
        }

        return $bands;
    }
}
