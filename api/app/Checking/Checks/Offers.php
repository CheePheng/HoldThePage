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
        'ironing' => '/\bironing\b|\bironed\b|\biron your\b|\bpressing service\b/i',
        'shoe-wash' => '/\bshoe[\s-]?(?:wash(?:ing)?|cleaning|care)\b|\bwash(?:ing)? (?:your )?(?:shoes|sneakers)\b|\bsneaker (?:wash|cleaning)\b/i',
        'pickup' => '/\bpick[\s-]?up(?: and | & |\/)?(?:delivery)?\b|\bhome delivery\b|\bdeliver(?:y|ed)\b/i',
        'dry-cleaning' => '/\bdry[\s-]?clean(?:ing|ed|er|ers)?\b/i',
    ];

    /** Things laundries often have, and that no fact sheet here lists. The client can't promise them. */
    private const array NOT_LISTED = [
        'air conditioning' => '/\bair[\s-]?con(?:ditioning|ditioned|d)?\b/i',
        'staff on site' => '/\b(?:friendly |helpful |our )?(?:staff|attendants?|team members?)\b|\bour (?:friendly )?team\b/i',
        'detergent' => '/\b(?:free |automatic(?:ally)? (?:dispensed )?|premium |quality |eco-friendly )(?:detergent|softener|soap)\b|\b(?:detergent|softener) (?:is |are )?(?:included|provided|dispensed|available)\b|\bvending machines?\b/i',
        'cameras' => '/\bcctv\b|\bsecurity cameras?\b|\b24[\s-]?hour security\b/i',
        'food and drinks' => '/\b(?:free|hot|complimentary) (?:coffee|tea|drinks?|snacks?|refreshments)\b|\b(?:coffee|snacks?|refreshments) (?:are |is )?(?:available|provided|for sale)\b/i',
        'seating' => '/\b(?:comfortable |comfy |cosy |cozy )?(?:seating|lounge|waiting area|sofas?|chairs?)\b/i',
        'a television' => '/\b(?:tv|television)\b/i',
        'an app or a loyalty card' => '/\bloyalty\b|\bmember(?:ship|s)\b|\b(?:our|mobile) app\b/i',
        'a discount' => '/\bdiscounts?\b|\bpromotions?\b|\bpromo\b|\bspecial offers?\b|\bvouchers?\b/i',
        'a change machine' => '/\b(?:coin|change) (?:changer|machine|dispenser)s?\b/i',
        'charging points' => '/\bcharg(?:e|ing) (?:points?|stations?|your phone)\b|\bpower (?:sockets?|outlets?)\b/i',
        'hot water' => '/\bhot[\s-]water\b|\bwarm[\s-]water\b/i',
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
            yield from $this->unlessDenied($proof, '/\bwi[\s-]?fi\b|\binternet\b/i', 'The page mentions “%s”. This shop has none.');
        }
        if ($sheet->parkingBays === 0) {
            yield from $this->unlessDenied($proof, '/\b(?:free |ample |easy )?parking\b|\bpark (?:right |just )?(?:outside|in front|at the door)\b/i', 'The page mentions “%s”. This shop has no parking.');
        }
        yield from $this->payments($proof, $sheet);
        foreach (self::NOT_LISTED as $what => $pattern) {
            yield from $this->unlessDenied($proof, $pattern, "The page mentions “%s”. The fact sheet says nothing about {$what}.");
        }
    }

    /** @return iterable<Spotted> */
    private function payments(Proof $proof, FactSheet $sheet): iterable
    {
        if (! $sheet->cards) {
            yield from $this->unlessDenied($proof, '/\b(?:(?:credit|debit|bank) (?:or \w+ )?)?cards?\b(?! (?:board|holder))/i', 'The page mentions “%s”. This shop doesn’t take cards.');
        }
        if (! $sheet->ewallet) {
            yield from $this->unlessDenied($proof, '/\be-?wallets?\b|\bqr (?:codes?|pay(?:ments?)?)\b/i', 'The page mentions “%s”. This shop doesn’t take e-wallets.');
        }
        if (! $sheet->cards && ! $sheet->ewallet) {
            yield from $this->unlessDenied($proof, '/\bcashless\b/i', 'The page says “%s”. This shop takes coins only.');
        }
    }

    /** @return iterable<Spotted> */
    private function unlessDenied(Proof $proof, string $pattern, string $message): iterable
    {
        foreach ($proof->find($pattern) as [$field, $text, $said, $at]) {
            // A customer may ask "Is there Wi-Fi?". What counts is the answer.
            if (str_ends_with($field, '.question') || Proof::isDenied($text, $at, strlen($said)) || $proof->retells($text, $at)) {
                continue;
            }
            yield Spotted::mistake($field, $text, $at, $said, sprintf($message, $said));
        }
    }
}
