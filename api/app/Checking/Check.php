<?php

namespace App\Checking;

interface Check
{
    /** @return iterable<Spotted> */
    public function look(Proof $proof): iterable;
}
