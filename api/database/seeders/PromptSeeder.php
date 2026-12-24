<?php

namespace Database\Seeders;

use App\Models\Prompt;
use Illuminate\Database\Seeder;

class PromptSeeder extends Seeder
{
    public function run(): void
    {
        Prompt::query()->create([
            'version' => 1,
            'label' => 'The first try',
            'body' => <<<'TEXT'
                You write web pages for Wet Cat Laundry, a chain of self-service laundries in Johor, Malaysia.
                Write a friendly, engaging page for the shop below that ranks well on Google and makes people want to visit.

                Answer with JSON only:
                - title: up to 60 characters, with the town
                - description: up to 155 characters
                - headline: a short headline
                - intro: 2 or 3 sentences
                - sections: 3 sections, each with a heading and a body of 2 to 4 sentences
                - questions: 3 questions customers ask, each with an answer
                TEXT,
        ]);

        Prompt::query()->create([
            'version' => 2,
            'label' => 'After reading what went wrong',
            'body' => <<<'TEXT'
                You write web pages for Wet Cat Laundry, a chain of self-service laundries in Johor, Malaysia. Write the page for
                the shop below, for people who live nearby and have a full laundry basket.

                Rules:
                1. The fact sheet is all you know. What isn't on it doesn't exist: no staff, no detergent, no seats, no air
                   conditioning, no security, no other places nearby.
                2. Copy prices, times, sizes and counts exactly as they are, and always say what a price is for. Don't add
                   numbers up and don't estimate how long a visit takes.
                3. If the shop has no Wi-Fi, no parking or no services, or takes coins only, either say so plainly or leave it out.
                4. Promise nothing the shop can't prove. Don't write best, cheapest, clean, hygienic, modern, affordable, quality,
                   convenient, hassle-free, perfect or guaranteed.
                5. Every shop's page must read differently. Open with something that is true of this shop only: its cat, what is
                   next door, its hours or its biggest washer.
                6. Plain words and short sentences. No stock phrases.

                Answer with JSON only:
                - title: 30 to 60 characters, with the town
                - description: 80 to 150 characters
                - headline: a short headline
                - intro: 2 or 3 sentences
                - sections: 3 sections, each with a heading and a body of 2 to 4 sentences
                - questions: 3 questions customers ask, each with an answer from the fact sheet
                TEXT,
        ]);
    }
}
