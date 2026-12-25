<?php

namespace App\Checking;

use App\Ai\AiService;
use App\Writing\FactSheet;
use App\Writing\PageCopy;
use App\Writing\UnreadableAnswer;

/**
 * Has an AI hide mistakes in a page that is right, to find out how many of them the checks notice.
 *
 * We could make the mistakes up ourselves, but then we would think of the ones we wrote checks for.
 */
final readonly class HiddenMistakes
{
    private const string TASK = <<<'TEXT'
        You test an editor. Below are the fact sheet of a shop and the page about it, which is right. Hide three mistakes in the
        page, each in another sentence. A mistake either changes a fact, so that it no longer agrees with the fact sheet, or
        adds something the shop offers that the fact sheet doesn't have.

        - Make them hard to notice: small and believable, the way a tired writer gets things wrong.
        - Take three different kinds of facts, not three prices.
        - Every mistake must be wrong for this fact sheet. Another way of saying the same thing is no mistake.

        Answer with JSON only: mistakes, a list of three, each with
        - field: where the sentence is, such as "intro" or "sections.1.body"
        - before: that sentence, copied from the page exactly as it is
        - after: the same sentence with the mistake in it
        - what: what is wrong now, in a few words
        TEXT;

    public function __construct(private AiService $ai, private string $model) {}

    /**
     * @param  list<array{field: string, before: string, after: string, what: string}>  $used  mistakes of earlier rounds
     * @return list<array{field: string, before: string, after: string, what: string}>
     */
    public function ask(string $about, FactSheet $sheet, PageCopy $copy, array $used = []): array
    {
        $others = $used === [] ? '' : "\n\nThese were used before, so hide others:\n".implode("\n", array_map(fn (array $mistake) => "- {$mistake['after']}", $used));
        $page = implode("\n", array_map(fn (string $field, string $text) => "{$field}: {$text}", array_keys($copy->fields()), $copy->fields()));
        $text = ['type' => 'string'];
        $answer = $this->ai->post('/chat/completions', $about, [
            'model' => $this->model,
            'messages' => [
                ['role' => 'system', 'content' => self::TASK],
                ['role' => 'user', 'content' => "Fact sheet:\n{$sheet->toText()}\n\nThe page:\n{$page}{$others}"],
            ],
            'max_tokens' => 700,
            'temperature' => 0.8,
            'response_format' => ['type' => 'json_schema', 'json_schema' => ['name' => 'mistakes', 'schema' => [
                'type' => 'object',
                'properties' => ['mistakes' => ['type' => 'array', 'items' => [
                    'type' => 'object',
                    'properties' => ['field' => $text, 'before' => $text, 'after' => $text, 'what' => $text],
                    'required' => ['field', 'before', 'after', 'what'],
                ]]],
                'required' => ['mistakes'],
            ]]],
        ])->json('choices.0.message.content');

        return self::read(is_string($answer) ? json_decode($answer, true) : $answer);
    }

    /** @return list<array{field: string, before: string, after: string, what: string}> */
    public static function read(mixed $answer): array
    {
        $mistakes = [];
        foreach (is_array($answer) && is_array($answer['mistakes'] ?? null) ? $answer['mistakes'] : [] as $row) {
            if (is_array($row) && isset($row['field'], $row['before'], $row['after'], $row['what'])) {
                $mistakes[] = ['field' => (string) $row['field'], 'before' => (string) $row['before'], 'after' => (string) $row['after'], 'what' => (string) $row['what']];
            }
        }

        return $mistakes;
    }

    /**
     * The page with this one mistake in it. Null when the AI didn't copy the sentence as it is, or didn't change it.
     *
     * @param  array{field: string, before: string, after: string, what: string}  $mistake
     */
    public static function hide(PageCopy $copy, array $mistake): ?PageCopy
    {
        $text = $copy->fields()[$mistake['field']] ?? null;
        if ($text === null || $mistake['before'] === $mistake['after'] || substr_count($text, $mistake['before']) !== 1) {
            return null;
        }
        try {
            return $copy->with($mistake['field'], str_replace($mistake['before'], $mistake['after'], $text));
        } catch (UnreadableAnswer) {
            return null;
        }
    }
}
