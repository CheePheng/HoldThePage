<?php

namespace App\Pictures;

/** The coats a cat can have here. The model that looks at a picture picks one of them. */
enum Coat: string
{
    case GreyTabby = 'a grey tabby';
    case OrangeTabby = 'an orange tabby';
    case BlackWhitePaws = 'a black cat with white paws';
    case WhiteBlackEar = 'a white cat with one black ear';
    case Calico = 'a calico';
    case BlackAndWhite = 'a black and white cat';
    case BrownTabby = 'a brown tabby with a white chest';
    case GingerAndWhite = 'a ginger and white cat';
    case SmokyGrey = 'a smoky grey cat';
    case Tortoiseshell = 'a tortoiseshell';
    case Cream = 'a cream cat';
    case Black = 'a black cat';

    /** Pairs that people mix up as well, so they count as the same. */
    public function looksLike(self $other): bool
    {
        $pair = [$this, $other];
        $alike = [
            [self::OrangeTabby, self::GingerAndWhite],
            [self::BlackAndWhite, self::BlackWhitePaws],
            [self::GreyTabby, self::SmokyGrey],
            [self::OrangeTabby, self::Cream],
        ];
        foreach ($alike as $known) {
            if (in_array($pair[0], $known, true) && in_array($pair[1], $known, true)) {
                return true;
            }
        }

        return $this === $other;
    }
}
