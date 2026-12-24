<?php

namespace App\Publishing;

/** The client's website. */
interface Press
{
    /** @throws PressUnavailable when it is worth trying again later */
    public function publish(PressOrder $order): PressReceipt;
}
