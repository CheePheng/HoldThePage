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
        'wash-and-fold' => '/\bwash[\s,-]*(?:dry[\s,-]*)?(?:and|&|n)[\s-]*fold\b|\bfolding service\b|\bdrop[\s-]?off (?:laundry|service)\b/i',
        'ironing' => '/\bironing\b|\bironed\b|\biron (?:your|it|them|an?)\b|\bpress(?:ing service| your)\b/i',
        'shoe-wash' => '/\bshoe[\s-]?(?:wash(?:ing|es)?|cleaning|care)\b|\b(?:wash|clean)(?:ing)? (?:your |my )?(?:shoes|sneakers)\b|\bsneaker (?:wash|cleaning)\b/i',
        'pickup' => '/\bpick-?up(?: and | & |\/)?(?:delivery)?\b|\bpick up (?:and|&|or) (?:deliver(?:y)?|drop)\b|\bwe (?:(?:can|will|also) )*(?:pick up|collect|deliver)\b|\bhome delivery\b|\bdeliver(?:y|ed)\b/i',
        'dry-cleaning' => '/\bdry[\s-]?clean(?:ing|ed|er|ers)?\b/i',
    ];

    /** What somebody at the shop does with their hands, by service. */
    private const array BY_HAND = ['wash-and-fold' => 'fold', 'ironing' => 'iron|press', 'shoe-wash' => 'shoe|sneaker', 'pickup' => 'pick|collect|deliver', 'dry-cleaning' => 'dry[\s-]?clean'];

    public const string WIFI = '/\bwi[\s-]?fi\b|\binternet\b/i';

    public const string PARKING = '/\b(?:free |ample |easy )?parking\b|\bpark (?:right |just )?(?:outside|in front|at the door|behind|beside|next to)\b|\b(?:leave|park) your (?:car|scooter|motorbike)\b|\broom for your car\b|\bfree bays\b/i';

    public const string CARDS = '/\b(?:(?:credit|debit|bank) (?:or \w+ )?)?cards?\b(?! (?:board|holder))/i';

    public const string WALLETS = '/\be-?wallets?\b|\bqr (?:codes?|pay(?:ments?)?)\b|\bpay (?:with|by|using) (?:your |my )?phone\b|\btap to pay\b|\bcontactless\b/i';

    /** "Leave your cards at home" is another way to say that nobody needs them. */
    private const string LEFT_AT_HOME = '/\b(?:leave|keep|stays?)\b.*\b(?:at home|pocket|purse|bag)\b|\b(?:look|hunt|search)(?:ing)? for\b.*\bparking\b/iu';

    /** Things laundries often have, and that no fact sheet here lists. The client can't promise them. */
    private const array NOT_LISTED = [
        'air conditioning' => '/\bair[\s-]?con(?:ditioning|ditioned|d)?\b|\b(?:an?|the|ceiling|electric) fans?\b(?! of)/i',
        'staff on site' => '/\b(?:friendly |helpful |our )?(?:staff|attendants?|team members?)\b|\bour (?:friendly )?team\b/i',
        'detergent' => '/\b(?:free |automatic(?:ally)? (?:dispensed )?|premium |quality |eco-friendly )(?:detergent|softener|soap)\b|\b(?:detergent|softener) (?:is |are )?(?:included|provided|dispensed|available)\b'
            .'|\bvending machines?\b|\b(?:sells?|buy|stocks?|offers?|provides?|supply|supplies) (?:\w+ ){0,2}?(?:detergent|softener|soap|washing powder)\b/i',
        'cameras' => '/\bcctv\b|\bsecurity cameras?\b|\b24[\s-]?hour security\b/i',
        'food and drinks' => '/\b(?:free|hot|complimentary) (?:coffee|tea|drinks?|snacks?|refreshments)\b|\b(?:coffee|snacks?|refreshments) (?:are |is )?(?:available|provided|for sale)\b/i',
        'seating' => '/\b(?:comfortable |comfy |cosy |cozy )?(?:seating|waiting (?:area|room)|sofas?|chairs?|benches|bench|stools?)\b|\b(?:a|the|our) lounge\b(?! in)/i',
        'a television' => '/\b(?:tv|television)\b/i',
        'an app or a loyalty card' => '/\bloyalty\b|\bmember(?:ship|s)\b(?! of the public)|\b(?:our|mobile) app\b/i',
        'a discount' => '/\bdiscounts?\b|\bpromotions?\b|\bpromo\b|\bspecial offers?\b|\bvouchers?\b/i',
        'a change machine' => '/\b(?:coin|change) (?:changer|machine|dispenser)s?\b/i',
        'charging points' => '/\bcharg(?:e|ing) (?:points?|stations?|your phone)\b|\bpower (?:sockets?|outlets?)\b/i',
        'hot water' => '/\bhot[\s-]water\b|\bwarm[\s-]water\b/i',
        'a toilet' => '/\btoilets?\b(?! (?:mats?|rugs?|seats?))|\b(?:rest|wash)rooms?\b/i',
        'a folding table' => '/\bfolding (?:tables?|area|station|counter)\b|\btables? (?:to|for) fold/i',
        'trolleys or baskets to borrow' => '/\btrolleys?\b|\bborrow\b/i',
        'a corner for children' => '/\b(?:kids?|children)[’\']?s? (?:corner|area|room)\b|\bplay (?:area|corner)\b|\bcorner for (?:kids|children)\b/i',
        'something to pass the time' => '/\bmagazines?\b|\bnewspapers?\b|\bshel(?:f|ves) (?:with|of|full of) \w+|\bmusic\b|\bwater (?:dispenser|cooler)\b|\blockers?\b/i',
        'how fast a service is' => '/\b(?:same|next)[\s-](?:day|morning)\b|\bovernight service\b|\bexpress (?:wash|service|cycle|laundry|dry)\b/i',
        'such a service' => '/\balterations?\b|\brepairs\b|\bmending\b|\bsewing\b|\btailoring\b|\bstain (?:removal|treatment)\b|\bcarpet (?:cleaning|washing)\b'
            .'|\bwe (?:(?:can|will|also) )*(?:clean (?!your)|repair|mend|sew|dye|steam)|\bwe (?:(?:can|will|also) )*wash (?:curtains|carpets|rugs|leather|duvets)\b/i',
        'anything for free but parking and Wi-Fi' => '/\b(?:first|second|third|fifth|tenth|next|every \w+) (?:wash|load|dry) (?:is )?(?:for )?free\b|(?<![\w-])free (?:wash(?:es)?|loads?|dry(?:ing)?|dryers?|fold(?:ing)?'
            .'|pick[\s-]?up|delivery|ironing|trials?|minutes?)\b|\b(?:drying|folding|pick[\s-]?up|delivery|ironing) is free\b|\bon (?:us|the house)\b/i',
        'how the machines are built' => '/\b(?:front|top)[\s-]load(?:ing|ers?)?\b|\btouch[\s-]?screens?\b|\bindustrial\b|\bbrand[\s-]new (?:washers?|dryers?|machines?)\b|\b(?:cold|hot|warm|gentle|quick|delicate|steam|rinse) (?:wash |rinse )?(?:programmes?|programs?|cycles?|settings?|function)\b/i',
        'booking' => '/\bbook(?:ing)? (?:a |your |the )?(?:machine|washer|dryer|slot|online)\b|\breserv(?:e|ations?)\b|\bbookings\b/i',
        'where the parking is' => '/\b(?:covered|shaded|sheltered|underground|basement|indoor|undercover|valet|roadside|secure|guarded) (?:car )?(?:park(?:ing)?|bays?)\b/i',
        'banknotes' => '/\bbank ?notes?\b|\bpaper money\b|\b(?:coins|cash) (?:and|or) notes\b|\bnotes (?:too|and coins|or coins)\b/i',
        'how old the shop is' => '/\bfor (?:(?:more than|over|almost|nearly) )?(?:\w+ )?(?:years|decades|generations)\b|\b(?:first|second|third) generation\b|\bfounded\b|\b(?:we|shop) (?:first )?opened (?:in|last|this)\b'
            .'|\bestablished in\b|\bfirst wet cat\b/i',
        'a last wash' => '/\blast (?:wash|entry)\b/i',
    ];

    public function look(Proof $proof): iterable
    {
        $sheet = $proof->sheet;

        foreach (self::SERVICES as $slug => $pattern) {
            if (! isset($sheet->services[$slug])) {
                yield from $this->unlessDenied($proof, $pattern, 'The page offers “%s”. This shop doesn’t have it.');
            }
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
            yield from $this->unlessDenied($proof, $pattern, "The page mentions “%s”. The fact sheet says nothing about {$what}.");
        }
    }

    /**
     * Parking and Wi-Fi cost nothing, wherever there is any.
     *
     * @return iterable<Spotted>
     */
    private function paid(Proof $proof): iterable
    {
        foreach ($proof->find('/\bpaid (?:parking|wi[\s-]?fi)\b|\bparking (?:fees?|costs|meters?)\b|\bpay for (?:the )?(?:parking|wi[\s-]?fi)\b|\bpay by the hour\b'
            .'|\b(?:parking|wi[\s-]?fi)\b[^.;,]{0,25}\b(?:for a (?:small )?fee|is extra|costs)\b/i') as [$field, $text, $said, $at]) {
            [$sentence, $start] = Proof::sentence($text, $at);
            if (! str_ends_with($field, '.question') && preg_match('/\b(?:no|not|never|without|nobody)\b|n[’\']t\b/iu', substr($sentence, 0, $at - $start)) !== 1) {
                yield Spotted::mistake($field, $text, $at, $said, "The page says “{$said}”. Parking and Wi-Fi cost nothing here.");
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
            if (str_ends_with($field, '.question') || Proof::isDenied($text, $at, strlen($said)) || $proof->retells($text, $at)
                || $this->isTheirOwn($text, $at, $said) || $this->doesTheWork($proof->sheet, $text, $at, $said)) {
                continue;
            }
            yield Spotted::mistake($field, $text, $at, $said, sprintf($message, $said));
        }
    }

    /** "Let our team do the folding": where the shop folds, somebody has to be there for it. */
    private function doesTheWork(FactSheet $sheet, string $text, int $at, string $said): bool
    {
        return preg_match('/\b(?:team|staff)\b/i', $said) === 1
            && array_any(array_intersect_key(self::BY_HAND, $sheet->services), fn (string $work) => preg_match("/\b(?:{$work})/i", Proof::sentence($text, $at)[0]) === 1);
    }

    /** "You wash and fold your clothes yourself", "leave your cards at home": the page speaks of the customer, not of the shop. */
    private function isTheirOwn(string $text, int $at, string $said): bool
    {
        [$sentence, $start] = Proof::sentence($text, $at);

        return preg_match('/\byou (?:(?:can|will|may) )?$/i', substr($sentence, 0, $at - $start)) === 1 && preg_match('/^(?:wash|iron|press)\b/i', $said) === 1
            || preg_match(self::LEFT_AT_HOME, $sentence) === 1 && preg_match('/card|wallet|parking/i', $said) === 1;
    }
}
