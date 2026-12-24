<?php

namespace App\Enums;

/** A mistake keeps a page off the website. A remark only costs points. */
enum Level: string
{
    case Mistake = 'mistake';
    case Remark = 'remark';
}
