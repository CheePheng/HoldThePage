<?php

namespace App\Writing;

use App\Ai\AiService;

/** Writes through any AI service that speaks the common chat format (OpenAI, Workers AI, a model on your own computer). */
final readonly class ChatWriter implements Writer
{
    public function __construct(private AiService $ai, private string $model) {}

    public function write(Brief $brief): WrittenDraft
    {
        $started = hrtime(true);

        $response = $this->ai->post('/chat/completions', $brief->key, [
            'model' => $this->model,
            'messages' => $this->messages($brief),
            'max_tokens' => 1600,
            'temperature' => 0.7,
            'response_format' => ['type' => 'json_schema', 'json_schema' => ['name' => 'page', 'schema' => self::schema()]],
        ]);
        $answer = $response->json('choices.0.message.content');

        return new WrittenDraft(
            copy: is_array($answer) ? PageCopy::fromArray($answer) : PageCopy::fromAnswer((string) $answer),
            model: (string) $response->json('model', $this->model),
            tokensIn: (int) $response->json('usage.prompt_tokens'),
            tokensOut: (int) $response->json('usage.completion_tokens'),
            tookMs: intdiv(hrtime(true) - $started, 1_000_000),
        );
    }

    /** @return list<array{role: string, content: string}> */
    private function messages(Brief $brief): array
    {
        $messages = [
            ['role' => 'system', 'content' => $brief->prompt],
            ['role' => 'user', 'content' => "Fact sheet:\n".$brief->sheet->toText()],
        ];
        if ($brief->lastDraft !== null) {
            $messages[] = ['role' => 'assistant', 'content' => (string) json_encode($brief->lastDraft, JSON_UNESCAPED_UNICODE)];
            $messages[] = ['role' => 'user', 'content' => $brief->mistakes === []
                ? 'The editor would like another version. Send the whole page again with the same facts, but with a new headline, a new opening and new wording throughout.'
                : "An editor found these problems:\n- ".implode("\n- ", $brief->mistakes)."\n\nSend the whole page again with these fixed. Keep the rest as it is."];
        }

        return $messages;
    }

    /** @return array<string, mixed> */
    private static function schema(): array
    {
        $text = ['type' => 'string'];
        $rows = fn (string $a, string $b) => ['type' => 'array', 'items' => [
            'type' => 'object', 'properties' => [$a => $text, $b => $text], 'required' => [$a, $b],
        ]];

        return [
            'type' => 'object',
            'properties' => [
                'title' => $text, 'description' => $text, 'headline' => $text, 'intro' => $text,
                'sections' => $rows('heading', 'body'), 'questions' => $rows('question', 'answer'),
            ],
            'required' => ['title', 'description', 'headline', 'intro', 'sections', 'questions'],
        ];
    }
}
