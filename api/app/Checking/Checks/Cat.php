<?php

namespace App\Checking\Checks;

use App\Checking\Check;
use App\Checking\Proof;
use App\Checking\Spotted;

/** The cat's name, coat, and whether it is a he or a she. It is what people remember about a shop, and what an AI likes to make up. */
final class Cat implements Check
{
    private const string COLOURS = 'black|white|gr[ea]y|ginger|orange|brown|cream|golden|silver|smoky|red|blue|striped|spotted|green|yellow|amber|pink';

    private const string KINDS = 'tabby|calico|tortoiseshell|(?:tuxedo|siamese|persian)(?= (?:cat|kitten|tom))';

    private const string CATS = 'cat|tabby|tomcat|tom|kitten|kitty|feline';

    private const string PARTS = 'fur|coat|paws?|ears?|chest|tail|nose|face|belly|stripes|spots|patch(?:es)?(?! of (?:the )?(?:sun|light|shade)| on (?:the|our) (?:floor|wall|window))|whiskers|eyes';

    /** What the two mixed coats are made of, so that "white with black and orange patches" is a calico. */
    private const array MIXED = ['calico' => ['white', 'black', 'ginger'], 'tortoiseshell' => ['black', 'ginger', 'brown']];

    /** Somebody else in the story, who may be a "he" on the page of a she-cat. */
    private const string PEOPLE = '/\b(?:postman|seller|owner|husband|wife|man|woman|boy|girl|driver|father|mother|son|daughter|uncle|aunt(?:ie)?|manager|doctor|customer|neighbour|visitor'
        .'|teacher|student|baker|butcher|barber|guard|dog)\b/i';

    /** Words that open a sentence and are nobody's name: "Inside, a grey tabby sleeps". */
    private const string NO_NAME = '/^(?:here|there|inside|outside|today|tonight|then|now|also|yes|no|and|but|so|meet|greet|pet|see|ask|say|this|that|sometimes|often|usually|look|watch|find|yet|still|once|upstairs|downstairs|meanwhile|what|who|where|why|when|how|which|sadly|\w{5,}ly|\w{4,}ing)$/i';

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
            // "Two cats", where the manager wrote "enough fur for a second cat".
            $theirWord = preg_match('/^two\b/i', $said) === 1 ? '(?:second|another) cat' : preg_quote((string) preg_replace('/s$/i', '', $said), '/');
            if (preg_match("/\\b{$theirWord}/i", (string) $proof->sheet->more) !== 1 && ! Proof::isDenied($text, $at, strlen($said))) {
                yield Spotted::mistake($field, $text, $at, $said, "The page mentions “{$said}”. This shop has one cat, {$proof->sheet->catName}.");
            }
        }
    }

    /** @return iterable<Spotted> */
    private function name(Proof $proof): iterable
    {
        $name = $proof->sheet->catName;
        $sheet = $proof->sheet->toText();

        foreach ($proof->find('/\b\p{Lu}\p{L}{3,}\b(?! your\b)/u') as [$field, $text, $said, $at]) {
            if (strlen($name) >= 4 && levenshtein(mb_strtolower($said), mb_strtolower($name)) === 1 && preg_match("/\\b{$said}\\b/iu", $sheet) !== 1) {
                yield Spotted::mistake($field, $text, $at, $said, "The page says {$said}. The cat’s name is {$name}.", $name);
            }
        }
        // A name at the start of a sentence looks like any other word there, unless the page says that it is the cat.
        foreach ($proof->find('/(?:^|(?<=[.!?] ))\p{Lu}\p{L}{2,}(?=(?:, | is )(?:our|the|an?) (?:[\w-]+ ){0,4}?(?:'.self::CATS.'|'.self::KINDS.')\b)/u') as [$field, $text, $said, $at]) {
            if (! str_ends_with($field, '.question') && $said !== $name && preg_match(self::NO_NAME, $said) !== 1 && preg_match("/\\b{$said}\\b/iu", $sheet) !== 1 && ! str_contains(Proof::sentence($text, $at)[0], $name)) {
                yield Spotted::mistake($field, $text, $at, $said, "The page calls the cat {$said}. Its name is {$name}.", $name);
            }
        }
        // "What is the cat called?" "Milo."
        foreach ($proof->copy->questions as $i => ['question' => $question, 'answer' => $answer]) {
            if (preg_match('/\b(?:cat|mascot)\b/i', $question) === 1 && preg_match('/^(?:who|what)\b/i', $question) === 1
                && preg_match('/^\p{Lu}\p{L}+(?=[.,!]|$)/u', $answer, $said) === 1 && $said[0] !== $name && preg_match(self::NO_NAME, $said[0]) !== 1 && preg_match("/\\b{$said[0]}\\b/iu", $sheet) !== 1) {
                yield Spotted::mistake("questions.{$i}.answer", $answer, 0, $said[0], "The page calls the cat {$said[0]}. Its name is {$name}.", $name);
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
        $mixed = array_find(self::MIXED, fn (array $colours, string $kind) => stripos($coat, $kind) !== false) ?? [];
        $right += ['patch' => $mixed, 'spot' => $mixed];

        foreach ($proof->find("/\\b{$pattern}\\b/iu") as [$field, $text, $said, $at]) {
            $part = $this->part($said);
            if ($part === 'coat' && (! $this->isAboutTheCat($proof, $text, $at) || preg_match('/\byour $/i', substr($text, 0, $at)) === 1)) {
                continue; // a white coat for the wash
            }
            if ($part === 'fur' || $part === 'coat') {
                $part = 'cat';
            }
            // "two black ears", when only one of them is
            $tooMany = preg_match('/ears$/i', $said) === 1 && preg_match('/\bone \w+ ear\b/i', $coat) === 1;
            // The rest of a white cat is white: its tail, and the other ear when "one black ear" is on the fact sheet.
            $colours = $this->colours($said);
            $rest = ! isset($right[$part]) || preg_match("/\\bone [\\w -]*{$part}\\b/i", $coat) === 1 ? $right['cat'] ?? [] : [];
            // "A black cat" is wrong for a calico, and "white, black and orange fur" is what a calico has.
            $rest = [...$rest, ...$part === 'cat' && count($colours) > 1 ? $mixed : []];
            if ($tooMany || array_diff($colours, $right[$part] ?? [], $rest) !== []) {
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

        foreach ($proof->find("/\\b(?:{$wrong})\\b(?! who\\b)/i") as [$field, $text, $said, $at]) {
            // With a postman in the story, "he" may be the postman, unless the sentence began with the cat and has nobody else in it.
            [$before] = Proof::around($text, $at, strlen($said));
            $othersToo = preg_match(self::PEOPLE, $line.' '.substr($text, 0, $at)) === 1;
            if ($othersToo && (! str_contains($before, $proof->sheet->catName) || preg_match(self::PEOPLE, $before) === 1)) {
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

        return preg_match('/^(?:'.self::CATS.'|'.self::KINDS.')$/', $last) === 1 ? 'cat' : (string) preg_replace('/(?<=patch)es$|s$/', '', $last);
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
