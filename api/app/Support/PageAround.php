<?php

namespace App\Support;

/** The page around PHP, when PHP runs inside a browser. It plays the network and the operating system. */
final class PageAround
{
    /**
     * Pauses this process until the page has an answer.
     *
     * "die" is how the page kills a process. It ends right here: no catch, no finally and no goodbye to the queue, like with
     * SIGKILL. (Never answering again would do the same, but the browser would keep all of its memory.)
     *
     * @param  array<string, mixed>  $message
     */
    public static function ask(array $message): string
    {
        // Provided by the WebAssembly build of PHP.
        $answer = (string) \post_message_to_js((string) json_encode($message));
        if ($answer === 'die') {
            exit(137);
        }

        return $answer;
    }
}
