<?php

namespace App\Pictures;

use App\Ai\AiService;

/** Shows the picture to a chat model that can see. It isn't told what the shop's cat looks like, or it would just agree. */
final readonly class VisionChat implements Looker
{
    public function __construct(private AiService $ai, private string $model, private int $timeout) {}

    public function look(string $about, Picture $picture): Seen
    {
        $coats = array_map(fn (Coat $coat) => $coat->value, Coat::cases());
        $response = $this->ai->post('/chat/completions', $about, [
            'model' => $this->model,
            'messages' => [
                ['role' => 'system', 'content' => 'You check photos for a website. Look closely and answer only what you see.'],
                ['role' => 'user', 'content' => [
                    ['type' => 'text', 'text' => "Answer with JSON:\n- cats: how many cats are in the photo\n- coat: which of these fits the cat best: "
                        .implode('; ', $coats)."\n- writing: are there letters, words or a logo anywhere\n- people: is any part of a person visible\n"
                        .'- body_is_right: does the cat have a normal body (one head, two ears, two eyes, at most four legs and one tail, nothing melted together)'],
                    ['type' => 'image_url', 'image_url' => ['url' => "data:{$picture->type};base64,".base64_encode($picture->bytes)]],
                ]],
            ],
            'max_tokens' => 200,
            'temperature' => 0,
            'response_format' => ['type' => 'json_schema', 'json_schema' => ['name' => 'seen', 'schema' => [
                'type' => 'object',
                'properties' => [
                    'cats' => ['type' => 'integer'],
                    'coat' => ['type' => 'string', 'enum' => $coats],
                    'writing' => ['type' => 'boolean'],
                    'people' => ['type' => 'boolean'],
                    'body_is_right' => ['type' => 'boolean'],
                ],
                'required' => ['cats', 'coat', 'writing', 'people', 'body_is_right'],
            ]]],
        ], $this->timeout);

        $said = $response->json('choices.0.message.content');
        if (is_string($said)) {
            $said = json_decode($said, true);
        }
        if (! is_array($said) || ! is_int($said['cats'] ?? null)) {
            throw new UnusablePicture('Nobody could say what is in the picture.');
        }

        return new Seen($said['cats'], Coat::tryFrom((string) ($said['coat'] ?? '')), ($said['writing'] ?? null) !== false,
            ($said['people'] ?? null) !== false, ($said['body_is_right'] ?? null) === true);
    }
}
