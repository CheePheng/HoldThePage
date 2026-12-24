<?php

namespace App\Pictures;

/** A picture as it came from the image model. */
final readonly class Picture
{
    public function __construct(public string $bytes, public string $type, public string $model, public int $tookMs) {}

    /** The name follows from the contents, so the same picture always has the same name and can be cached for ever. */
    public function fileName(string $slug): string
    {
        $ending = match ($this->type) {
            'image/webp' => 'webp',
            'image/png' => 'png',
            default => 'jpg',
        };

        return $slug.'-'.substr(hash('sha256', $this->bytes), 0, 10).'.'.$ending;
    }

    public static function typeOf(string $bytes): string
    {
        return match (true) {
            str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP' => 'image/webp',
            str_starts_with($bytes, "\x89PNG") => 'image/png',
            str_starts_with($bytes, "\xFF\xD8") => 'image/jpeg',
            default => throw new UnusablePicture('The answer is no picture.'),
        };
    }
}
