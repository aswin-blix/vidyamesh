<?php

namespace App\Platform\Documents\Rendering;

use App\Platform\Files\FileStorage;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use DateTimeInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/** The filters a document template may use besides Twig's basic ones (document 11, Section 3). */
final class DocumentFilters extends AbstractExtension
{
    public const NAMES = ['inr', 'number_in', 'words', 'date', 'mask_aadhaar', 'qr', 'image'];

    public function getFilters(): array
    {
        return [
            new TwigFilter('inr', [self::class, 'inr']),
            new TwigFilter('number_in', [self::class, 'indianNumber']),
            new TwigFilter('words', [AmountInWords::class, 'rupees']),
            new TwigFilter('date', [self::class, 'date']),
            new TwigFilter('mask_aadhaar', [self::class, 'maskAadhaar']),
            new TwigFilter('qr', [self::class, 'qr'], ['is_safe' => ['html']]),
            new TwigFilter('image', [self::class, 'image'], ['is_safe' => ['html']]),
        ];
    }

    /** ₹12,34,567.50 */
    public static function inr(string|int|float|null $amount): string
    {
        if ($amount === null || $amount === '') {
            return '';
        }

        $value = BigDecimal::of((string) $amount)->toScale(2, RoundingMode::HalfUp);
        $sign = $value->isNegative() ? '-' : '';
        [$whole, $fraction] = explode('.', (string) $value->abs());

        return $sign.'₹'.self::group($whole).'.'.$fraction;
    }

    /** 12,34,567 (and any decimals as given) */
    public static function indianNumber(string|int|float|null $number): string
    {
        if ($number === null || $number === '') {
            return '';
        }

        $text = (string) BigDecimal::of((string) $number);
        $sign = str_starts_with($text, '-') ? '-' : '';
        $parts = explode('.', ltrim($text, '-'), 2);

        return $sign.self::group($parts[0]).(isset($parts[1]) ? '.'.$parts[1] : '');
    }

    /** DD/MM/YYYY. A date stays that date; a moment in time is shown in Indian time. */
    public static function date(string|DateTimeInterface|null $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            return CarbonImmutable::createFromFormat('!Y-m-d', $value)?->format('d/m/Y') ?? '';
        }

        return CarbonImmutable::parse($value)->setTimezone('Asia/Kolkata')->format('d/m/Y');
    }

    /** XXXX XXXX 1234: only the last four digits are ever printed. */
    public static function maskAadhaar(string|int|null $number): string
    {
        $digits = preg_replace('/\D/', '', (string) $number) ?? '';

        return strlen($digits) === 12 ? 'XXXX XXXX '.substr($digits, -4) : 'XXXX XXXX XXXX';
    }

    /** A QR code of the text, drawn as SVG, $size pixels wide. */
    public static function qr(string|int|null $text, int $size = 96): string
    {
        $options = new QROptions(['outputInterface' => QRMarkupSVG::class, 'outputBase64' => true, 'addQuietzone' => true, 'quietzoneSize' => 1]);
        $size = max(32, min(400, $size));
        $src = (new QRCode($options))->render((string) $text);

        return '<img class="qr" src="'.$src.'" width="'.$size.'" height="'.$size.'" alt="">';
    }

    /** A picture of this school's, by file ID, put into the page itself (Chromium may load nothing). */
    public static function image(?string $fileId, int $width = 120): string
    {
        $src = $fileId === null || $fileId === '' ? null : app(FileStorage::class)->inlineImage($fileId);

        return $src === null ? '' : '<img src="'.$src.'" width="'.max(16, min(800, $width)).'" alt="">';
    }

    /** Indian digit grouping: the last three digits, then pairs. */
    private static function group(string $digits): string
    {
        if (strlen($digits) <= 3) {
            return $digits;
        }

        $last = substr($digits, -3);
        $rest = substr($digits, 0, -3);
        $pairs = str_split(strrev($rest), 2);

        return strrev(implode(',', $pairs)).','.$last;
    }
}
