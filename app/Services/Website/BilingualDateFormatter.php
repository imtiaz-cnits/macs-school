<?php

namespace App\Services\Website;

use Carbon\CarbonInterface;

class BilingualDateFormatter
{
    /** @var array<int, string> */
    private const BN_MONTHS = [
        1  => 'জানুয়ারি',
        2  => 'ফেব্রুয়ারি',
        3  => 'মার্চ',
        4  => 'এপ্রিল',
        5  => 'মে',
        6  => 'জুন',
        7  => 'জুলাই',
        8  => 'আগস্ট',
        9  => 'সেপ্টেম্বর',
        10 => 'অক্টোবর',
        11 => 'নভেম্বর',
        12 => 'ডিসেম্বর',
    ];

    /** @var array<string, string> */
    private const BN_DIGITS = [
        '0' => '০',
        '1' => '১',
        '2' => '২',
        '3' => '৩',
        '4' => '৪',
        '5' => '৫',
        '6' => '৬',
        '7' => '৭',
        '8' => '৮',
        '9' => '৯',
    ];

    public static function toBanglaDigits(string|int $value): string
    {
        return strtr((string) $value, self::BN_DIGITS);
    }

    /**
     * e.g. ['bn' => '১০ ডিসেম্বর ২০২৬', 'en' => '10 Dec 2026']
     *
     * @return array{bn: string, en: string}
     */
    public static function formatFullDate(CarbonInterface $date): array
    {
        $day = self::toBanglaDigits($date->format('d'));
        $monthBn = self::BN_MONTHS[(int) $date->format('n')] ?? $date->format('M');
        $yearBn = self::toBanglaDigits($date->format('Y'));

        return [
            'bn' => "{$day} {$monthBn} {$yearBn}",
            'en' => $date->format('d M Y'),
        ];
    }

    /**
     * e.g. ['bn' => '১০', 'en' => '10']
     *
     * @return array{bn: string, en: string}
     */
    public static function formatDay(CarbonInterface $date): array
    {
        $dayEn = $date->format('d');

        return [
            'bn' => self::toBanglaDigits($dayEn),
            'en' => $dayEn,
        ];
    }

    /**
     * e.g. ['bn' => 'ডিসেম্বর ২০২৬', 'en' => 'Dec 2026']
     *
     * @return array{bn: string, en: string}
     */
    public static function formatMonthYear(CarbonInterface $date): array
    {
        $monthBn = self::BN_MONTHS[(int) $date->format('n')] ?? $date->format('M');
        $yearBn = self::toBanglaDigits($date->format('Y'));

        return [
            'bn' => "{$monthBn} {$yearBn}",
            'en' => $date->format('M Y'),
        ];
    }
}
