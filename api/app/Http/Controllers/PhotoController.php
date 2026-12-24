<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\Response;

final class PhotoController extends Controller
{
    public function __invoke(string $file, Filesystem $files): Response
    {
        abort_unless($files->exists("photos/{$file}"), 404, 'There is no such picture.');
        $type = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][pathinfo($file, PATHINFO_EXTENSION)];

        return response((string) $files->get("photos/{$file}"), 200, [
            'Content-Type' => $type, 'Cache-Control' => 'public, max-age=31536000, immutable', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
