<?php

namespace App\Checking;

enum NumberKind: string
{
    case Phone = 'phone';
    case Money = 'money';
    case AllDay = 'allday';
    case Clock = 'clock';
    case Weight = 'weight';
    case Minutes = 'minutes';
    case Percent = 'percent';
    case EveryDay = 'everyday';
    case House = 'house';
    case Count = 'count';
    case Other = 'other';
}
