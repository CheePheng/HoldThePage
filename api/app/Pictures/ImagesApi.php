<?php

namespace App\Pictures;

use App\Ai\AiService;

/** Any service with the common "images/generations" endpoint. */
final readonly class ImagesApi implements Painter
{
    public function __construct(private AiService $ai, private string $model) {}

    public function paint(string $about, string $wish): Picture
    {
        $started = hrtime(true);
        $response = $this->ai->post('/images/generations', $about, [
            'model' => $this->model, 'prompt' => $wish, 'size' => '1024x1024', 'response_format' => 'b64_json',
        ]);
        $bytes = base64_decode((string) $response->json('data.0.b64_json'), true);
        if ($bytes === false || $bytes === '') {
            throw new UnusablePicture('The answer holds no picture.');
        }

        return new Picture($bytes, Picture::typeOf($bytes), $this->model, intdiv(hrtime(true) - $started, 1_000_000));
    }
}
