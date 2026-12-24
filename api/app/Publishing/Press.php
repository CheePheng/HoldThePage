<?php

namespace App\Publishing;

/** The client's website. */
interface Press
{
    /** @throws PressUnavailable when it is worth trying again later */
    public function publish(PressOrder $order): PressReceipt;

    /**
     * Puts a file on the website and returns its address. Its name follows from its contents, so sending it again is harmless.
     *
     * @throws PressUnavailable
     */
    public function upload(string $file, string $bytes): string;
}
