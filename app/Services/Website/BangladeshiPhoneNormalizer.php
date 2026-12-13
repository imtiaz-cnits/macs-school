<?php

namespace App\Services\Website;

class BangladeshiPhoneNormalizer
{
    /** @var array<string, string> */
    private const BANGLA_TO_ASCII_DIGITS = [
        '০' => '0',
        '১' => '1',
        '২' => '2',
        '৩' => '3',
        '৪' => '4',
        '৫' => '5',
        '৬' => '6',
        '৭' => '7',
        '৮' => '8',
        '৯' => '9',
    ];

    /**
     * Canonicalize Bangladeshi mobile inputs into strict 11-digit `01[3-9]XXXXXXXX` format.
     * Supports Bangla digits, `+880`, `880`, `01...`, `1...`, spaces, hyphens, and parentheses.
     * Rejects multi-number strings (`,`/`/`/`;`/`|`) and invalid prefixes/lengths.
     */
    public function normalize(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $trimmed = trim($raw);
        if ($trimmed === '' || preg_match('/[,\/;|]/', $trimmed) === 1) {
            return null;
        }

        $ascii = strtr($trimmed, self::BANGLA_TO_ASCII_DIGITS);
        $digits = (string) preg_replace('/[^0-9]/', '', $ascii);

        if (preg_match('/^8801[3-9][0-9]{8}$/', $digits) === 1) {
            return substr($digits, 2);
        }

        if (preg_match('/^01[3-9][0-9]{8}$/', $digits) === 1) {
            return $digits;
        }

        if (preg_match('/^1[3-9][0-9]{8}$/', $digits) === 1) {
            return '0' . $digits;
        }

        return null;
    }

    /**
     * Mask a valid BD mobile number as `017****4362`.
     */
    public function maskPhone(?string $raw): ?string
    {
        $normalized = $this->normalize($raw);
        if ($normalized === null) {
            return null;
        }

        return substr($normalized, 0, 3) . '****' . substr($normalized, -4);
    }

    /**
     * Mask all leading characters except the last `$visible` characters (e.g., `******4276`).
     */
    public function maskTrailing(?string $raw, int $visible = 4): ?string
    {
        if ($raw === null) {
            return null;
        }

        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        $len = mb_strlen($trimmed, 'UTF-8');
        $keep = max(0, $visible);

        if ($len <= $keep) {
            return str_repeat('*', $len);
        }

        return str_repeat('*', $len - $keep) . mb_substr($trimmed, -$keep, null, 'UTF-8');
    }
}
