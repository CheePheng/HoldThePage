<?php

namespace App\Checking\Checks;

use App\Checking\Check;
use App\Checking\Proof;
use App\Checking\Spotted;
use App\Writing\FactSheet;

/** What a visitor is told they can get at the shop. */
final class Offers implements Check
{
    public const array SERVICES = [
        'wash-and-fold' => '/\bwash[\s,-]*(?:dry[\s,-]*)?(?:and|&|n)[\s-]*fold\b|\bfolding service\b|\bdrop[\s-]?off (?:laundry|service)\b|\b(?:we|let us)(?: (?:can|will|also|wash|dry|and),?)* fold\b/i',
        'ironing' => '/\bironing\b|\bironed\b|\biron (?:your|it|them|an?|shirts?|clothes)\b|\bpress(?:ing service| your)\b|\bwe(?: (?:can|will|also|wash|dry|and),?)* iron\b/i',
        'shoe-wash' => '/\bshoe[\s-]?(?:wash(?:ing|es)?|cleaning|care)\b|\b(?:wash|clean)(?:ing)? (?:your |my )?(?:shoes|sneakers)\b|\bsneaker (?:wash|cleaning)\b/i',
        'pickup' => '/\bpick-?up(?: and | & |\/)?(?:delivery)?\b|\bpick up (?:and|&|or) (?:deliver(?:y)?|drop)\b|\bwe (?:(?:can|will|also|come to) )*(?:pick up|collect|deliver)\b|\b(?:let us|(?:ask|call|have) us(?: to)?|(?:driver|team|staff)(?: (?:will|can))?) picks? up\b'
            .'|\bhome delivery\b|\bdeliver(?:y|ed)\b|\bwe bring (?:it|them|your \w+|everything)\b/i',
        'dry-cleaning' => '/\bdry[\s-]?clean(?:ing|ed|er|ers)?\b/i',
    ];

    /** What somebody at the shop does with their hands, by service. */
    public const array BY_HAND = ['wash-and-fold' => 'fold', 'ironing' => 'iron|press', 'shoe-wash' => 'shoe|sneaker', 'pickup' => 'pick|collect|deliver', 'dry-cleaning' => 'dry[\s-]?clean|clean (?:suits?|dress(?:es)?|jackets?|coats?|curtains)'];

    /** Work of any kind, for the shops that are self-service only. */
    private const string ANY_WORK = '/\bleave your (?:laundry|clothes|shoes|shirts) with us\b|\bdrop your (?:laundry|clothes) off\b|\bwe do (?:it for you|the rest|your laundry)\b/i';

    public const string WIFI = '/\bwi[\s-]?fi\b|\binternet\b/i';

    public const string PARKING = '/\b(?:free |ample |easy )?parking\b|\bpark (?:right |just )?(?:outside|in front|at the door|behind|beside|next to)\b|\b(?:leave|park) your (?:car|scooter|motorbike)\b(?! at home)|\broom for your car\b|\bfree bays\b/i';

    public const string CARDS = '/\b(?:(?:credit|debit|bank) (?:or \w+ )?)?cards?\b(?! (?:board|holder))/i';

    public const string WALLETS = '/\be-?wallets?\b|\bqr (?:codes?|pay(?:ments?)?)\b|\bpay (?:with|by|using) (?:your |my )?phone\b|\btap to pay\b|\bcontactless\b/i';

    /** "Leave your cards at home" and "you don’t need a card" offer nothing. The \0 stands where the cards are. */
    private const string LEFT_AT_HOME = '/\b(?:leave|keep)\b(?:(?!at home|pocket|purse|bag)[^.;:])*\0[^.;:]*?\b(?:at home|pocket|purse|bag)\b|\0[^.;:]*?\bstays?\b[^.;:]*?\b(?:at home|pocket|purse|bag)\b'
        .'|\b(?:ha(?:ve|s)|needs?) to (?:look|hunt|search) for\b[^.;:,]*\0|\b(?:can|may) forget (?:about )?(?:your )?\0|(?:\b(?:no|not|never|nobody)|n[’\']t) needs?(?: (?:for|to (?:bring|carry|have|use)|an?|any|your))* \0/iu';

    /** Things laundries often have, and that no fact sheet here lists. The client can't promise them. */
    private const array NOT_LISTED = [
        'air conditioning' => '/\bair[\s-]?con(?:ditioning|ditioned|d)?\b|\b(?:an?|the|ceiling|electric) fans?\b(?! of)/i',
        'staff on site' => '/\b(?:friendly |helpful |our )?(?:staff|attendants?|team members?)\b|\bour (?:friendly )?team\b/i',
        'detergent' => '/\b(?:free |automatic(?:ally)? (?:dispensed )?|premium |quality |eco-friendly )(?:detergent|softener|soap)\b|\b(?:detergent|softener) (?:is |are )?(?:included|provided|dispensed|available)\b'
            .'|\bvending machines?\b|\b(?:sells?|buy|stocks?|offers?|provides?|supply|supplies) (?:\w+ ){0,2}?(?:detergent|softener|soap|washing powder)\b/i',
        'cameras' => '/\bcctv\b|\bsecurity cameras?\b|\b24[\s-]?hour security\b/i',
        'food and drinks' => '/\b(?:free|hot|complimentary) (?:coffee|tea|drinks?|snacks?|refreshments)\b|\b(?:coffee|snacks?|refreshments) (?:are |is )?(?:available|provided|for sale)\b/i',
        'seating' => '/\b(?:comfortable |comfy |cosy |cozy )?(?:seating|waiting (?:area|room|lounge)|sofas?|chairs?|benches|bench|stools?)\b|\ba lounge\b(?! in)|\b(?:the|our) lounge\b/i',
        'a television' => '/\b(?:tv|television)\b/i',
        'an app or a loyalty card' => '/\bloyalty\b|\bmember(?:ship|s)\b(?! of the public)|\b(?:our|mobile) app\b/i',
        'a discount' => '/\bdiscounts?\b|\bpromotions?\b|\bpromo\b|\bspecial offers?\b|\bvouchers?\b/i',
        'a change machine' => '/\b(?:coin|change) (?:changer|machine|dispenser)s?\b/i',
        'charging points' => '/\bcharg(?:e|ing) (?:points?|stations?|your phone)\b|\bpower (?:sockets?|outlets?)\b/i',
        'hot water' => '/\bhot[\s-]water\b|\bwarm[\s-]water\b/i',
        'a toilet' => '/\btoilets?\b(?! (?:mats?|rugs?|seats?))|\b(?:rest|wash)rooms?\b/i',
        'a folding table' => '/\bfolding (?:tables?|areas?|stations?|counters?|corner|space|room)\b|\btables? (?:to|for) fold/i',
        'trolleys or baskets to borrow' => '/\btrolleys?\b|\bborrow (?:[\w-]+ ){0,3}baskets?\b/i',
        'a corner for children' => '/\b(?:kids?|children)[’\']?s? (?:corner|area|room)\b|\bplay (?:area|corner)\b|\bcorner for (?:kids|children)\b/i',
        'something to pass the time' => '/\bmagazines?\b|\bnewspapers?\b|\bshel(?:f|ves) (?:with|of|full of) \w+|\bmusic\b|\bwater (?:dispenser|cooler)\b|\blockers?\b/i',
        'how fast a service is' => '/\b(?:ready|done|finished|folded|returned|collect|pick (?:it|them) up|deliver\w*)\b[^.;]{0,40}\K\b(?:same|next)[\s-](?:day|morning)\b|\b(?:same|next)[\s-](?:day|morning) (?:service|return|delivery|collection)\b|\bovernight service\b|\bexpress (?:wash|service|cycle|laundry|dry)\b/i',
        'drying shoes' => '/\bshoe[\s-]dry(?:ing|ers?)\b|\bshoe[\s-]?(?:wash(?:ing)?|cleaning) and \Kdry(?:ing)?\b(?=(?:[^.;,]|\.\d){0,60}\bpair\b)/i',
        'such a service' => '/\balterations?\b|\brepairs\b|\bmending\b|\bsewing\b|\btailoring\b|\bstain (?:removal|treatment)\b|\bcarpet (?:cleaning|washing)\b'
            .'|\bwe (?:(?:can|will|also) )*(?:clean (?!your|shoes|sneakers)|repair|mend|sew|dye|steam)|\bwe (?:(?:can|will|also) )*wash (?:curtains|carpets|rugs|leather|duvets)\b/i',
        'anything for free but parking and Wi-Fi' => '/\b(?:first|second|third|fifth|tenth|next|every \w+) (?:wash|load|dry) (?:is )?(?:for )?free\b|(?<![\w-])free (?:wash(?:es)?|loads?|dry(?:ing)?|dryers|fold(?:ing)?'
            .'|pick[\s-]?up|delivery|ironing|trials?|minutes?)\b|\b(?:drying|folding|pick[\s-]?up|delivery|ironing) is free\b|\bon (?:us|the house)\b/i',
        'how the machines are built' => '/\b(?:front|top)[\s-]load(?:ing|ers?)?\b|\btouch[\s-]?screens?\b|\bindustrial\b|\bbrand[\s-]new (?:washers?|dryers?|machines?)\b|\b(?:cold|hot|warm|gentle|quick|delicate|steam|rinse) (?:wash |rinse )?(?:programmes?|programs?|cycles?|settings?|function)\b/i',
        'booking' => '/(?<!no need to )\bbook(?:ing)? (?:a |your |the )?(?:machine|washer|dryer|slot|online)\b|\breserv(?:e|ations?)\b|\bbookings\b/i',
        'where the parking is' => '/\b(?:covered|shaded|sheltered|underground|basement|indoor|undercover|valet|roadside|secure|guarded) (?:car )?(?:park(?:ing)?|bays?)\b/i',
        // "Cash" means notes as well, unless the page says "cash (coins)". "Out of cash?" offers nothing.
        'banknotes' => '/\bcash\b(?! \(coins|[^.!?]{0,30}\?|-free)|\bbank ?notes?\b|\bpaper money\b|\b(?:coins|cash) (?:and|or) notes\b|\bnotes (?:too|and coins|or coins)\b/i',
        'how old the shop is' => '/\bfor (?:(?:more than|over|almost|nearly) )?(?:\w+ )?(?:years|decades|generations)\b|\b(?:first|second|third) generation\b|\bfounded\b|\b(?:we|shop) (?:first )?opened (?:in|last|this)\b'
            .'|\bestablished in\b|\bfirst wet cat\b/i',
        'a last wash' => '/\blast (?:wash|entry)\b/i',
    ];

    private const string FEE = '(?:fees?|surcharges?|(?:extra|additional|small|service|processing|handling) (?:charges?|costs?))';

    /** What costs nothing: parking and Wi-Fi, wherever there are any, and to pay in one way or another. */
    private const array FEES = [
        'Parking and Wi-Fi cost nothing here.' => '/\bpaid (?:parking|wi[\s-]?fi)\b|\bparking (?:fees?|costs(?! (?:you )?nothing)|meters?)\b|\bpay for (?:the )?(?:parking|wi[\s-]?fi)\b|\bpay by the hour\b'
            .'|\b(?:parking|wi[\s-]?fi)\b[^.;,]{0,25}\b(?:for a (?:small )?fee|is extra|costs(?! (?:you )?nothing))\b/i',
        'The fact sheet says nothing about a fee for paying.' => '/\b(?:pay\w*|cards?|coins?|e-?wallets?)\b[^.;]{0,40}?\K\b(?:for|with|at|plus|subject to|carr(?:y|ies)|ha(?:s|ve)|adds?) (?:an? )?(?:(?!(?:no|zero|the|our|all|any)\b)[\w%-]+ ){0,2}'.self::FEE.'\b'
            .'|\b(?:'.self::FEE.'|extra) (?:for|on) (?:paying|cards?|coins?|e-?wallets?)\b|\b(?:cards?|coins?|e-?wallets?) costs? (?:an? (?:little|bit) )?(?:extra|more)\b/i',
    ];

    public function look(Proof $proof): iterable
    {
        $sheet = $proof->sheet;

        foreach (self::SERVICES as $slug => $pattern) {
            if (! isset($sheet->services[$slug])) {
                yield from $this->unlessDenied($proof, $pattern, 'The page offers “%s”. This shop doesn’t have it.');
            }
        }
        if ($sheet->services === []) {
            yield from $this->unlessDenied($proof, self::ANY_WORK, 'The page says “%s”. This shop is self-service only.');
        }
        if (! $sheet->wifi) {
            yield from $this->unlessDenied($proof, self::WIFI, 'The page mentions “%s”. This shop has none.');
        }
        if ($sheet->parkingBays === 0) {
            yield from $this->unlessDenied($proof, self::PARKING, 'The page mentions “%s”. This shop has no parking.');
        }
        yield from $this->paid($proof);
        yield from $this->payments($proof, $sheet);
        foreach (self::NOT_LISTED as $what => $pattern) {
            foreach ($this->unlessDenied($proof, $pattern, "The page mentions “%s”. The fact sheet says nothing about {$what}.") as $spot) {
                // The manager wrote about it: "Halia sits in the laundry trolley".
                if (stripos((string) $sheet->more, (string) $spot->said) === false) {
                    yield $spot;
                }
            }
        }
    }

    /** @return iterable<Spotted> */
    private function paid(Proof $proof): iterable
    {
        foreach (self::FEES as $why => $pattern) {
            foreach ($proof->find($pattern) as [$field, $text, $said, $at]) {
                [$before] = Proof::around($text, $at, 0);
                // "There is no fee for cards." "Parking fees? None."
                $isNone = preg_match('/\b(?:no|not|never|without|nobody|nothing|neither)\b|n[’\']t\b/iu', $before) === 1 || Proof::isDenied($text, $at, strlen($said));
                if (! str_ends_with($field, '.question') && ! $isNone) {
                    yield Spotted::mistake($field, $text, $at, $said, "The page says “{$said}”. {$why}");
                }
            }
        }
        foreach ($proof->copy->questions as $i => ['question' => $question, 'answer' => $answer]) {
            if (preg_match('/\b(?:pay for|cost|charge|fee)\b/i', $question) === 1 && preg_match('/\bparking\b|\bwi[\s-]?fi\b/i', $question) === 1 && preg_match('/^yes\b/i', $answer, $yes) === 1) {
                yield Spotted::mistake("questions.{$i}.answer", $answer, 0, $yes[0], "The answer is “{$yes[0]}”. Parking and Wi-Fi cost nothing here.");
            }
        }
    }

    /** @return iterable<Spotted> */
    private function payments(Proof $proof, FactSheet $sheet): iterable
    {
        if (! $sheet->cards) {
            yield from $this->unlessDenied($proof, self::CARDS, 'The page mentions “%s”. This shop doesn’t take cards.');
        }
        if (! $sheet->ewallet) {
            yield from $this->unlessDenied($proof, self::WALLETS, 'The page mentions “%s”. This shop doesn’t take e-wallets.');
        }
        if (! $sheet->cards && ! $sheet->ewallet) {
            yield from $this->unlessDenied($proof, '/\bcashless\b/i', 'The page says “%s”. This shop takes coins only.');
        }
    }

    /** A pattern without its slashes, to build a longer one around it. */
    public static function inner(string $pattern): string
    {
        return substr($pattern, 1, (int) strrpos($pattern, '/') - 1);
    }

    /** @return iterable<Spotted> */
    private function unlessDenied(Proof $proof, string $pattern, string $message): iterable
    {
        foreach ($proof->find($pattern) as [$field, $text, $said, $at]) {
            // A customer may ask "Is there Wi-Fi?". What counts is the answer.
            $fine = str_ends_with($field, '.question') || $this->isTheStory($proof, $text, $at, $said) || $this->isTheirWork($proof->sheet, $text, $at, $said)
                || ! $this->isPushed($text, $at) && (Proof::isDenied($text, $at, strlen($said)) || $this->isTheirOwn($text, $at, $said));
            if (! $fine) {
                yield Spotted::mistake($field, $text, $at, $said, sprintf($message, $said));
            }
        }
    }

    /** "You don’t have to do the ironing", "never have to look for parking", "no more ironing": a "no" that promises the thing. */
    private function isPushed(string $text, int $at): bool
    {
        [$before] = Proof::around($text, $at, 0);

        return preg_match('/\byou (?:do not|don[’\']t|won[’\']t|never) (?:have|need) to (?:do|look for|hunt for|search for) (?:your |the |any )?$|^(?:do not|don[’\']t) do (?:your |the )?$|\bno more $/iu', $before) === 1;
    }

    /** "She sleeps on ironed shirts" and "our cat was delivered by mistake" are about the cat. "She sleeps while we iron your shirts" is an offer as well. */
    private function isTheStory(Proof $proof, string $text, int $at, string $said): bool
    {
        $before = substr($text, 0, $at);

        return $proof->retells($text, $at) && preg_match('/\b(?:we|our|us)(?: \w+){0,2} $/i', $before) !== 1 && stripos($said, 'we ') !== 0 || preg_match('/\b(?:cat|s?he) was $/i', $before) === 1;
    }

    /** "Let our team do the folding", "we clean suits": where the shop folds or dry-cleans, that is what it offers. */
    private function isTheirWork(FactSheet $sheet, string $text, int $at, string $said): bool
    {
        return preg_match('/\b(?:team|staff)\b|^we\b.*\bclean\b/i', $said) === 1
            && array_any(array_intersect_key(self::BY_HAND, $sheet->services), fn (string $work) => preg_match("/\b(?:{$work})/i", Proof::sentence($text, $at)[0]) === 1);
    }

    /** "You wash and fold your clothes yourself", "leave your cards at home": the page speaks of the customer, not of the shop. */
    private function isTheirOwn(string $text, int $at, string $said): bool
    {
        [$before, $after] = Proof::around($text, $at, strlen($said));
        $isWork = preg_match('/^(?:wash|iron|press)/i', $said) === 1;

        return match (true) {
            // "You can wash and fold here", "you won’t need to iron them". But not "you don’t have to iron your shirts, we do it".
            $isWork && preg_match('/\byou(?:[’\']ll)? (?:(?:can|will|may|must|should|do not|will not|won[’\']t|don[’\']t|have to|need to) )*$/iu', $before) === 1 => preg_match('/\bwe(?:[’\']ll)? (?:do (?:it|that|them|this)|can|will|iron|fold|press|take care)\b|\bto us\b/iu', $after) !== 1
                    // Folding is something people do at the shop. An iron would have to be there.
                    && (stripos($said, 'wash') === 0 || preg_match('/\bhere\b/i', $after) !== 1),
            // "Wash and fold at your own pace", "iron your shirts at home", "less ironing to do", "if your shirt is ironed".
            $isWork && preg_match('/\bwe (?:\w+ )?$/i', $before) !== 1 && preg_match('/^[^.;,]{0,25}\b(?:yourself|your own pace|at home)\b/i', $after) === 1,
            $isWork && preg_match('/\bless $|\b(?:if|when|once) your \w+ (?:is|are) $/i', $before) === 1 => true,
            // "Use your own Wi-Fi", "for ironing you need your own iron".
            preg_match('/\byour own $/i', $before) === 1, preg_match('/\b(?:need|use|bring) your own(?: iron)?\s*(?:[.,;!]|$)/i', $after) === 1 => true,
            preg_match('/^(?:magazine|newspaper)/i', $said) === 1 => preg_match('/\bbring\b[^.;]*$/i', $before) === 1,
            preg_match('/card|wallet|cash|parking/i', $said) === 1 => preg_match('/\buntil\b/i', $after) !== 1 && preg_match(self::LEFT_AT_HOME, "{$before}\0{$after}") === 1,
            default => false,
        };
    }
}
