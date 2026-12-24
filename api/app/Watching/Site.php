<?php

namespace App\Watching;

/** One website somebody relies on. */
final readonly class Site
{
    public string $host;

    /** The part that somebody had to register. */
    public string $domain;

    public function __construct(
        public string $name,
        public string $url,
        /** Words a visitor must be able to see there. A server can answer "200 OK" with an empty page. */
        public string $shows,
    ) {
        $this->host = (string) parse_url($url, PHP_URL_HOST);
        $this->domain = implode('.', array_slice(explode('.', $this->host), -2));
    }
}
