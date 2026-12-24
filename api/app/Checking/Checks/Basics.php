<?php

namespace App\Checking\Checks;

use App\Checking\Check;
use App\Checking\Proof;
use App\Checking\Spotted;

/** What a search engine and a hurried reader need: the town in the title, a length that isn't cut off, enough to read. */
final class Basics implements Check
{
    public function look(Proof $proof): iterable
    {
        $copy = $proof->copy;
        $title = mb_strlen($copy->title);
        $description = mb_strlen($copy->description);

        if (mb_stripos($copy->title, $proof->sheet->town) === false) {
            yield Spotted::remark('title', $copy->title, 0, $copy->title, "The title doesn’t say {$proof->sheet->town}.", 15);
        } elseif ($title > 65) {
            yield Spotted::remark('title', $copy->title, 0, $copy->title, "The title has {$title} characters. Google cuts it off at about 60.", 5);
        }
        if ($description > 165) {
            yield Spotted::remark('description', $copy->description, 0, $copy->description, "The description has {$description} characters. Google cuts it off at about 155.", 5);
        } elseif ($description < 60) {
            yield Spotted::remark('description', $copy->description, 0, $copy->description, "The description is only {$description} characters long.", 5);
        }

        $words = str_word_count(implode(' ', $copy->fields()));
        if ($words < 140) {
            yield Spotted::remark('intro', $copy->intro, 0, $copy->intro, "The page has only {$words} words.", 15);
        }
        if (count($copy->questions) < 3) {
            yield Spotted::remark('questions.0.question', $copy->questions[0]['question'], 0, $copy->questions[0]['question'], 'Fewer than three questions.', 5);
        }
    }
}
