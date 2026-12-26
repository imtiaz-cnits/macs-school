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

    /**
     * Format a 24h ("10:30", "15:00") or 12h ("10:30 AM", "03:00 PM") time string
     * into bilingual Bangla & English display labels.
     *
     * @return array{bn: string, en: string}|null
     */
    public static function formatTime(?string $time): ?array
    {
        $trimmed = trim((string) ($time ?? ''));
        if ($trimmed === '') {
            return null;
        }

        $hour24 = null;
        $minute = null;

        if (preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', $trimmed, $m)) {
            $h = (int) $m[1];
            $min = (int) $m[2];
            if ($h >= 0 && $h <= 23 && $min >= 0 && $min <= 59) {
                $hour24 = $h;
                $minute = $min;
            }
        } elseif (preg_match('/^(\d{1,2}):(\d{2})\s*(AM|PM)$/i', $trimmed, $m)) {
            $h = (int) $m[1];
            $min = (int) $m[2];
            $meridiem = strtoupper($m[3]);
            if ($h >= 1 && $h <= 12 && $min >= 0 && $min <= 59) {
                if ($meridiem === 'AM') {
                    $hour24 = $h === 12 ? 0 : $h;
                } else {
                    $hour24 = $h === 12 ? 12 : $h + 12;
                }
                $minute = $min;
            }
        }

        if ($hour24 === null || $minute === null) {
            return [
                'bn' => self::toBanglaDigits($trimmed),
                'en' => $trimmed,
            ];
        }

        $hour12 = $hour24 % 12;
        if ($hour12 === 0) {
            $hour12 = 12;
        }

        $hh = str_pad((string) $hour12, 2, '0', STR_PAD_LEFT);
        $mm = str_pad((string) $minute, 2, '0', STR_PAD_LEFT);
        $ampm = $hour24 < 12 ? 'AM' : 'PM';

        $periodBn = match (true) {
            $hour24 >= 5 && $hour24 < 12  => 'সকাল',
            $hour24 >= 12 && $hour24 < 15 => 'দুপুর',
            $hour24 >= 15 && $hour24 < 18 => 'বিকাল',
            $hour24 >= 18 && $hour24 < 20 => 'সন্ধ্যা',
            default                       => 'রাত',
        };

        return [
            'bn' => "{$periodBn} " . self::toBanglaDigits("{$hh}:{$mm}") . ' মি.',
            'en' => "{$hh}:{$mm} {$ampm}",
        ];
    }

    /**
     * Format a video duration string (e.g. "02:45" or "02:45 min") bilingually.
     *
     * @return array{bn: string, en: string}|null
     */
    public static function formatDuration(?string $duration): ?array
    {
        $trimmed = trim((string) ($duration ?? ''));
        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/^(\d{1,2}:\d{2}(?::\d{2})?)(?:\s*(?:min|mins|minutes|মিনিট))?$/i', $trimmed, $m)) {
            $clock = $m[1];

            return [
                'bn' => self::toBanglaDigits($clock) . ' মিনিট',
                'en' => "{$clock} min",
            ];
        }

        return [
            'bn' => self::toBanglaDigits($trimmed),
            'en' => $trimmed,
        ];
    }
}
