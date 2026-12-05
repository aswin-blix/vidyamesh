<?php

namespace App\Platform\Messaging;

/**
 * How many units a text costs: 160 characters per unit in plain English (153 when split),
 * 70 in Tamil, Hindi or anything outside the GSM alphabet (67 when split).
 */
final class SmsUnits
{
    public static function count(string $text): int
    {
        $length = mb_strlen($text);
        $unicode = preg_match('/[^\x0A\x0D\x20-\x7E£¥èéùìòÇØøÅå€]/u', $text) === 1;
        [$single, $part] = $unicode ? [70, 67] : [160, 153];

        return $length <= $single ? 1 : (int) ceil($length / $part);
    }
}
