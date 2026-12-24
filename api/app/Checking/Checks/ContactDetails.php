<?php

namespace App\Checking\Checks;

use App\Checking\Check;
use App\Checking\NumberKind;
use App\Checking\Proof;
use App\Checking\Spotted;

/** The phone number and the street. A customer who drives to the wrong street doesn't come back. */
final class ContactDetails implements Check
{
    public function look(Proof $proof): iterable
    {
        $phone = (int) preg_replace('/\D/', '', $proof->sheet->phone);
        foreach ($proof->each(NumberKind::Phone) as [$field, $text, $number]) {
            if ($number->value !== $phone) {
                yield Spotted::mistake($field, $text, $number->at, $number->text,
                    "The page says {$number->text}. The shop’s number is {$proof->sheet->phone}.", $proof->sheet->phone);
            }
        }

        $street = $this->plain($proof->sheet->street);
        foreach ($proof->find('/\b(?:\d+[A-Za-z]?,?\s+)?Jalan\s+[A-Z][\w’\']*(?:\s+(?:[A-Z][\w’\']*|\d+))*/u') as [$field, $text, $said, $at]) {
            $withoutNumber = preg_replace('/^\d+[A-Za-z]? /', '', $street);
            if (! in_array($this->plain($said), [$street, $withoutNumber], true)) {
                yield Spotted::mistake($field, $text, $at, $said,
                    "The page says {$said}. The shop is at {$proof->sheet->street}.", $proof->sheet->street);
            }
        }
    }

    private function plain(string $address): string
    {
        return strtolower((string) preg_replace(['/,/', '/\s+/'], ['', ' '], trim($address)));
    }
}
