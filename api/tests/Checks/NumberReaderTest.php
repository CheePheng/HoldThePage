<?php

namespace Tests\Checks;

use App\Checking\Number;
use App\Checking\NumberReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NumberReaderTest extends TestCase
{
    /** @param list<string> $expected */
    #[DataProvider('sentences')]
    public function test_it_knows_what_a_number_means(string $sentence, array $expected): void
    {
        $read = array_map(fn (Number $n) => "{$n->kind->value} {$n->value}".($n->of === null ? '' : " {$n->of}"), NumberReader::read($sentence));

        $this->assertSame($expected, $read);
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function sentences(): iterable
    {
        yield 'prices' => ['RM5, RM 8.50 or 14 ringgit, and 50 sen more', ['money 500', 'money 850', 'money 1400', 'money 50']];
        yield 'times of day' => ['from 6 am to 11.30pm, or 7:00 until midnight', ['clock 360', 'clock 1410', 'clock 420', 'clock 1440']];
        yield 'noon and dotted letters' => ['12 p.m. is noon, 12 a.m. is not', ['clock 720', 'clock 720', 'clock 0']];
        yield 'all day' => ['open 24 hours, 24/7 and round the clock', ['allday 0', 'allday 0', 'allday 0']];
        yield 'a list of sizes' => ['washers for 10, 15 and 25 kg', ['weight 10', 'weight 15', 'weight 25']];
        yield 'sizes joined to the word' => ['our 15kg and 25-kg machines', ['weight 15', 'weight 25']];
        yield 'counts in words' => ['Twelve washers, eight big dryers and 4 parking bays', ['count 12 washers', 'count 8 dryers', 'count 4 bays']];
        yield 'a count before a size' => ['six 10 kg washers', ['count 6 washers', 'weight 10']];
        yield 'how many sizes' => ['three sizes of washers', ['count 3 sizes']];
        yield 'durations' => ['32 minutes, half an hour, an hour or two hours', ['minutes 32', 'minutes 30', 'minutes 60', 'minutes 120']];
        yield 'an address and a phone' => ['12 Jalan Sabun, call 07-555 0112', ['house 12', 'phone 75550112']];
        yield 'the rest' => ['since 2012, 98% of customers, 7 days a week', ['other 2012', 'percent 98', 'everyday 7']];
        yield 'words that only look like numbers' => ['one of the places to be, someone said', []];
    }
}
