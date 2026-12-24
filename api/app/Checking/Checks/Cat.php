<?php

namespace App\Checking\Checks;

use App\Checking\Check;
use App\Checking\Proof;
use App\Checking\Spotted;

/** The cat's name, coat, and whether it is a he or a she. It is what people remember about a shop, and what an AI likes to make up. */
final class Cat implements Check
{
    private const string COLOURS = 'black|white|gr[ea]y|ginger|orange|brown|cream|golden|silver|smoky|red|blue|striped|spotted|green|yellow|amber|pink';

    private const string KINDS = 'tabby|calico|tortoiseshell|tuxedo|siamese|persian';

    private const string CATS = 'cat|tabby|tomcat|tom|kitten|kitty|feline';

    private const string PARTS = 'fur|coat|paws?|ears?|chest|tail|nose|face|belly|stripes|spots|patch(?:es)?|whiskers|eyes';

    /** Somebody else the manager wrote about, who may be a "he" on the page of a she-cat. */
    private const string PEOPLE = '/\b(?:postman|seller|owner|husband|wife|man|woman|boy|girl|driver|father|mother|son|daughter|uncle|aunt(?:ie)?|manager|doctor|dog)\b/i';

    /** Words that open a sentence and are nobody's name: "Inside, a grey tabby sleeps". */
    private const string NO_NAME = '/^(?:here|there|inside|outside|today|tonight|then|now|also|yes|no|and|but|so|meet|greet|pet|see|ask|say|this|that|sometimes|often|usually|look|watch|find|yet|still|once|upstairs|downstairs|meanwhile)$/i';

    private const array OTHER = ['he' => 'she', 'she' => 'he', 'him' => 'her', 'himself' => 'herself', 'herself' => 'himself', 'his' => 'her', 'hers' => 'his', 'her' => null];

    public function look(Proof $proof): iterable
    {
        yield from $this->name($proof);
        yield from $this->coat($proof);
        yield from $this->heOrShe($proof);
        yield from $this->company($proof);
    }

    /**
     * One cat in every shop, and no other animal unless the manager wrote about it.
     *
     * @return iterable<Spotted>
     */
    private function company(Proof $proof): iterable
    {
        foreach ($proof->find('/\b(?:kittens?|pupp(?:y|ies)|dogs?|parrots?|rabbits?|hamsters?)\b|\b(?:two|three|four|five|both|several|\d+) (?:\w+ )?cats\b/i') as [$field, $text, $said, $at]) {
            if (stripos((string) $proof->sheet->more, $said) === false && ! Proof::isDenied($text, $at, strlen($said))) {
                yield Spotted::mistake($field, $text, $at, $said, "The page mentions “{$said}”. This shop has one cat, {$proof->sheet->catName}.");
            }
        }
    }

    /** @return iterable<Spotted> */
    private function name(Proof $proof): iterable
    {
        $name = $proof->sheet->catName;
        $sheet = $proof->sheet->toText();

        foreach ($proof->find('/\b\p{Lu}\p{L}{3,}\b/u') as [$field, $text, $said, $at]) {
            if (strlen($name) >= 4 && levenshtein(mb_strtolower($said), mb_strtolower($name)) === 1 && preg_match("/\\b{$said}\\b/iu", $sheet) !== 1) {
                yield Spotted::mistake($field, $text, $at, $said, "The page says {$said}. The cat’s name is {$name}.", $name);
            }
        }
        // A name at the start of a sentence looks like any other word there, unless the page says that it is the cat.
        foreach ($proof->find('/(?:^|(?<=[.!?] ))\p{Lu}\p{L}{2,}(?=(?:, | is )(?:our|the|an?) (?:[\w-]+ ){0,4}?(?:'.self::CATS.'|'.self::KINDS.')\b)/u') as [$field, $text, $said, $at]) {
            if ($said !== $name && preg_match(self::NO_NAME, $said) !== 1 && preg_match("/\\b{$said}\\b/iu", $sheet) !== 1 && ! str_contains(Proof::sentence($text, $at)[0], $name)) {
                yield Spotted::mistake($field, $text, $at, $said, "The page calls the cat {$said}. Its name is {$name}.", $name);
            }
        }
    }

    /** @return iterable<Spotted> */
    private function coat(Proof $proof): iterable
    {
        $coat = $proof->sheet->catCoat;
        $facts = "{$coat} {$proof->sheet->more}";
        $colours = '(?:'.self::COLOURS.')(?:(?:,? and |, |[ -])(?:'.self::COLOURS.'))*';
        $pattern = "(?:an? )?{$colours}[ -](?:".self::CATS.'|'.self::KINDS.'|'.self::PARTS.')';

        // "a white cat with one black ear" is a white cat and a black ear, not the other way round.
        $right = [];
        preg_match_all("/\\b{$pattern}\\b/iu", $facts, $known);
        foreach ($known[0] as $phrase) {
            $right[$this->part($phrase)] = [...$right[$this->part($phrase)] ?? [], ...$this->colours($phrase)];
        }

        foreach ($proof->find("/\\b{$pattern}\\b/iu") as [$field, $text, $said, $at]) {
            $part = $this->part($said);
            if ($part === 'coat' && ! $this->isAboutTheCat($proof, $text, $at)) {
                continue; // a white coat for the wash
            }
            if ($part === 'fur' || $part === 'coat') {
                $part = 'cat';
            }
            // "two black ears", when only one of them is
            $tooMany = preg_match('/ears$/i', $said) === 1 && preg_match('/\bone \w+ ear\b/i', $coat) === 1;
            if ($tooMany || array_diff($this->colours($said), $right[$part] ?? []) !== []) {
                yield Spotted::mistake($field, $text, $at, $said, "The page says “{$said}”. {$proof->sheet->catName} is {$coat}.", $part === 'cat' ? $this->sameArticle($said, $coat) : null);
            }
        }
        foreach ($proof->find('/\b(?:'.self::KINDS.')\b/iu') as [$field, $text, $said, $at]) {
            if (stripos($facts, $said) === false) {
                yield Spotted::mistake($field, $text, $at, $said, "The page says “{$said}”. {$proof->sheet->catName} is {$coat}.", $this->sameArticle($said, $coat));
            }
        }
        // "Stokin is black", "she’s mostly white".
        $name = preg_quote($proof->sheet->catName, '/');
        foreach ($proof->find("/\\b(?:{$name}|she|he)(?:[’']s| is) (?:(?:all|mostly|completely|entirely|mainly) )?\\K(?:".self::COLOURS.')\b(?! (?:'.self::CATS.'|'.self::KINDS.')\b)/iu') as [$field, $text, $said, $at]) {
            if (array_diff($this->colours($said), $this->colours($facts)) !== []) {
                yield Spotted::mistake($field, $text, $at, $said, "The page says “{$said}”. {$proof->sheet->catName} is {$coat}.");
            }
        }
    }

    /** @return iterable<Spotted> */
    private function heOrShe(Proof $proof): iterable
    {
        $line = (string) $proof->sheet->more;
        if (preg_match('/\b(?:(he|him|his|himself)|she|hers?|herself)\b/i', $line, $first) !== 1) {
            return; // the manager didn't say
        }
        $wrong = isset($first[1]) ? 'she|hers?|herself' : 'he|him|his|himself';
        $othersToo = preg_match(self::PEOPLE, $line) === 1;

        foreach ($proof->find("/\\b(?:{$wrong})\\b(?! who\\b)/i") as [$field, $text, $said, $at]) {
            [$sentence, $start] = Proof::sentence($text, $at);
            // The part since the cat was last named. Without a name in it, or with the postman, "he" may be the postman.
            $since = strrchr(str_replace($proof->sheet->catName, "\0", substr($sentence, 0, $at - $start)), "\0");
            if ($othersToo && ($since === false || preg_match(self::PEOPLE, $since) === 1)) {
                continue;
            }
            $right = self::OTHER[strtolower($said)];
            yield Spotted::mistake($field, $text, $at, $said, "The page says “{$said}”. {$proof->sheet->catName} is a ".(isset($first[1]) ? 'he' : 'she').'.',
                $right === null || ctype_lower($said[0]) ? $right : ucfirst($right));
        }
    }

    private function isAboutTheCat(Proof $proof, string $text, int $at): bool
    {
        return preg_match('/\b(?:cat|'.preg_quote($proof->sheet->catName, '/').')\b/iu', Proof::sentence($text, $at)[0]) === 1;
    }

    /** What the colours belong to: the whole cat, or its paws, ears and so on. */
    private function part(string $phrase): string
    {
        $words = preg_split('/[\s-]+/', strtolower($phrase)) ?: [''];
        $last = (string) end($words);

        return preg_match('/^(?:'.self::CATS.'|'.self::KINDS.')$/', $last) === 1 ? 'cat' : (string) preg_replace('/s$/', '', $last);
    }

    /** @return list<string> */
    private function colours(string $phrase): array
    {
        preg_match_all('/\b(?:'.self::COLOURS.')\b/i', $phrase, $words);

        return array_map(fn (string $word) => strtr(strtolower($word), ['gray' => 'grey', 'orange' => 'ginger']), $words[0]);
    }

    /** The coat from the fact sheet, to stand where these words are: "a black cat" for "a white cat", "calico" for "tabby". */
    private function sameArticle(string $said, string $coat): string
    {
        $main = (string) preg_replace('/ with .*$/', '', $coat);

        return preg_match('/^an? /i', $said) === 1 ? $main : (string) preg_replace('/^an? /', '', $main);
    }
}
