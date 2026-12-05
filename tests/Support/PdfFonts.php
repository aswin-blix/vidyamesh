<?php

namespace Tests\Support;

/**
 * The fonts embedded in a PDF from Chromium and the characters each was used to draw, read
 * from their ToUnicode maps. Shows that Hindi or Tamil text was drawn with a font that has
 * those letters, rather than as empty boxes.
 */
final class PdfFonts
{
    /** @return array<string, string> font name (without its subset prefix) => the characters it drew */
    public static function read(string $pdf): array
    {
        preg_match_all('#\n(\d+) 0 obj\s*<<(.*?)>>\s*(stream\r?\n)?#s', $pdf, $objects, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $dictionaries = [];
        $streams = [];

        foreach ($objects as $object) {
            $number = $object[1][0];
            $dictionaries[$number] = $object[2][0];
            if (isset($object[3]) && $object[3][1] >= 0) {
                $start = $object[0][1] + strlen($object[0][0]);
                $streams[$number] = substr($pdf, $start, (int) strpos($pdf, 'endstream', $start) - $start);
            }
        }

        $fonts = [];
        foreach ($dictionaries as $dictionary) {
            if (preg_match('#/BaseFont\s*/(?:[A-Z]{6}\+)?([^\s/]+).*/ToUnicode\s+(\d+) 0 R#s', $dictionary, $m) && isset($streams[$m[2]])) {
                $fonts[$m[1]] = ($fonts[$m[1]] ?? '').self::characters((string) @gzuncompress(rtrim($streams[$m[2]], "\r\n")));
            }
        }

        return $fonts;
    }

    private static function characters(string $cmap): string
    {
        $text = '';
        preg_match_all('#beginbf(char|range)(.*?)endbf\1#s', $cmap, $blocks, PREG_SET_ORDER);

        foreach ($blocks as $block) {
            if ($block[1] === 'char') {
                preg_match_all('#<[0-9A-Fa-f]+>\s*<([0-9A-Fa-f]+)>#', $block[2], $pairs);
                foreach ($pairs[1] as $hex) {
                    $text .= self::utf16($hex);
                }
            } else {
                preg_match_all('#<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>#', $block[2], $ranges, PREG_SET_ORDER);
                foreach ($ranges as [, $from, $to, $first]) {
                    for ($i = 0; $i <= hexdec($to) - hexdec($from); $i++) {
                        $text .= self::utf16(sprintf('%04X', hexdec($first) + $i));
                    }
                }
            }
        }

        return $text;
    }

    private static function utf16(string $hex): string
    {
        return str_replace("\0", '', (string) mb_convert_encoding((string) hex2bin($hex), 'UTF-8', 'UTF-16BE'));
    }
}
