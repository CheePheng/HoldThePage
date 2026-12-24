<?php

namespace App\Checking\Checks;

use App\Checking\Check;
use App\Checking\NumberKind;
use App\Checking\Proof;
use App\Checking\Spotted;

/** The phone number and the street. A customer who drives to the wrong street doesn't come back. */
final class ContactDetails implements Check
{
    private const string STREET = '/\b(?:\d+[A-Za-z]?,?\s+)?(?:Jalan|Jln\.?|Lorong|Lebuh|Persiaran)\s+[A-Z][\w’\']*(?:\s+(?:[A-Z][\w’\']*|\d+))*/u';

    public function look(Proof $proof): iterable
    {
        $phone = (int) preg_replace('/\D/', '', $proof->sheet->phone);
        foreach ($proof->each(NumberKind::Phone) as [$field, $text, $number]) {
            if ($number->value !== $phone) {
                yield Spotted::mistake($field, $text, $number->at, $number->text,
                    "The page says {$number->text}. The shop’s number is {$proof->sheet->phone}.", $proof->sheet->phone);
            }
        }

        $street = $this->words($proof->sheet->street);
        $name = array_slice($street, 1);
        foreach ($proof->find(self::STREET) as [$field, $text, $said, $at]) {
            // In a title the town may follow, or any other word: "Jalan Sabun Opening Hours". Only as many words as the street has count.
            $numbered = preg_match('/^\d/', $said) === 1;
            $right = $numbered ? $street : $name;
            $said = implode('', array_slice(preg_split('/(?<=\s)(?=\S)/u', $said) ?: [], 0, count($right)));
            $said = rtrim($said);
            if ($this->words($said) !== $right) {
                yield Spotted::mistake($field, $text, $at, $said,
                    "The page says {$said}. The shop is at {$proof->sheet->street}.", $proof->sheet->street);
            }
        }
    }

    /** @return list<string> */
    private function words(string $address): array
    {
        return preg_split('/\s+/', strtolower((string) preg_replace(['/,/', '/\bJln\b\.?/i'], ['', 'Jalan'], trim($address)))) ?: [];
    }
}
