<?php

namespace App\Writing;

use JsonSerializable;

/** The words of one page, as the AI hands them in. Prices, hours and the address are printed from the database, not from here. */
final readonly class PageCopy implements JsonSerializable
{
    /**
     * @param  list<array{heading: string, body: string}>  $sections
     * @param  list<array{question: string, answer: string}>  $questions
     */
    public function __construct(
        public string $title,
        public string $description,
        public string $headline,
        public string $intro,
        public array $sections,
        public array $questions,
    ) {}

    /** @param array<array-key, mixed> $data */
    public static function fromArray(array $data): self
    {
        $text = function (string $key) use ($data): string {
            $value = $data[$key] ?? null;
            if (! is_string($value) || trim($value) === '') {
                throw new UnreadableAnswer("The answer has no {$key}.");
            }

            return trim($value);
        };

        return new self(
            title: $text('title'),
            description: $text('description'),
            headline: $text('headline'),
            intro: $text('intro'),
            sections: array_map(
                fn (array $row) => ['heading' => $row[0], 'body' => $row[1]],
                self::rows($data, 'sections', ['heading', 'body']),
            ),
            questions: array_map(
                fn (array $row) => ['question' => $row[0], 'answer' => $row[1]],
                self::rows($data, 'questions', ['question', 'answer']),
            ),
        );
    }

    /** Models like to wrap JSON in a code fence or add a sentence before it, so take what is between the outer braces. */
    public static function fromAnswer(string $answer): self
    {
        $start = strpos($answer, '{');
        $end = strrpos($answer, '}');
        if ($start === false || $end === false || $end < $start) {
            throw new UnreadableAnswer('The answer holds no JSON.');
        }
        $data = json_decode(substr($answer, $start, $end - $start + 1), true);
        if (! is_array($data)) {
            throw new UnreadableAnswer('The answer is broken JSON: '.json_last_error_msg().'.');
        }

        return self::fromArray($data);
    }

    /**
     * Every piece of text with its place on the page, so a finding can point at it.
     *
     * @return array<string, string>
     */
    public function fields(): array
    {
        $fields = [
            'title' => $this->title,
            'description' => $this->description,
            'headline' => $this->headline,
            'intro' => $this->intro,
        ];
        foreach ($this->sections as $i => $section) {
            $fields["sections.{$i}.heading"] = $section['heading'];
            $fields["sections.{$i}.body"] = $section['body'];
        }
        foreach ($this->questions as $i => $question) {
            $fields["questions.{$i}.question"] = $question['question'];
            $fields["questions.{$i}.answer"] = $question['answer'];
        }

        return $fields;
    }

    /** The same copy with one field changed. */
    public function with(string $field, string $text): self
    {
        $data = $this->jsonSerialize();
        if (data_get($data, $field) === null) {
            throw new UnreadableAnswer("There is no field {$field}.");
        }
        data_set($data, $field, $text);

        return self::fromArray($data);
    }

    /** @return array{title: string, description: string, headline: string, intro: string, sections: list<array{heading: string, body: string}>, questions: list<array{question: string, answer: string}>} */
    public function jsonSerialize(): array
    {
        return [
            'title' => $this->title,
            'description' => $this->description,
            'headline' => $this->headline,
            'intro' => $this->intro,
            'sections' => $this->sections,
            'questions' => $this->questions,
        ];
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @param  array{string, string}  $keys
     * @return non-empty-list<array{string, string}>
     */
    private static function rows(array $data, string $key, array $keys): array
    {
        $rows = [];
        foreach (is_array($data[$key] ?? null) ? $data[$key] : [] as $row) {
            $first = is_array($row) ? ($row[$keys[0]] ?? null) : null;
            $second = is_array($row) ? ($row[$keys[1]] ?? null) : null;
            if (! is_string($first) || ! is_string($second) || trim($first) === '' || trim($second) === '') {
                throw new UnreadableAnswer("One of the {$key} is incomplete.");
            }
            $rows[] = [trim($first), trim($second)];
        }
        if ($rows === []) {
            throw new UnreadableAnswer("The answer has no {$key}.");
        }

        return $rows;
    }
}
