<?php

namespace App\Services\Imports;

/**
 * Pure-PHP deterministic converter for Bijoy Classic ANSI (`SutonnyMJ`) strings
 * into canonical UTF-8 Unicode Bengali text.
 *
 * Includes:
 * - Idempotency guard (already-Unicode Bengali text passes through untouched)
 * - Full SutonnyMJ vowel, consonant, digit, kar, and conjunct mapping (including `iæ` -> `রু` and `ÿ`/`¶` -> `ক্ষ`)
 * - Accurate visual-to-logical reordering for pre-base kars (`ি`, `ে`, `ৈ`),
 *   two-part kars (`ে`+`া` -> `ো`, `ে`+`ৗ` -> `ৌ`), and post-base reph (`©` -> `র্`).
 */
class BijoyToUnicodeConverter
{
    private const HALANT = '্';
    private const REPH_SENTINEL = "\u{E001}";

    /** @var array<string, string> Pre-pass normalization for common Bijoy typing duplicates */
    private const PRE_MAP = [
        'yy'             => 'y',
        'vv'             => 'v',
        '„„'             => '„',
        "\u{00AD}\u{00AD}" => "\u{00AD}",
        'y&'             => 'y',
        '„&'             => '„',
        '‡u'             => 'u‡',
        '†u'             => 'u†',
        'wu'             => 'uw',
        ' ,'             => ',',
        ' |'             => '|',
    ];

    /** @var array<string, string> Multi-character Bijoy sequences resolved before single glyphs */
    private const MULTI_CHAR_MAP = [
        'Av' => 'আ',
        'iæ' => 'রু',
        'i“' => 'রু',
        'iƒ' => 'রূ',
        'Mæ' => 'গু',
        'kæ' => 'শু',
        'n' . 'æ' => 'হু',
        'mæ' => 'সু',
    ];

    /** @var array<string, string> Single-character SutonnyMJ / Bijoy ANSI glyph map */
    private const GLYPH_MAP = [
        // Independent Vowels
        'A' => 'অ',
        'B' => 'ই',
        'C' => 'ঈ',
        'D' => 'উ',
        'E' => 'ঊ',
        'F' => 'ঋ',
        'G' => 'এ',
        'H' => 'ঐ',
        'I' => 'ও',
        'J' => 'ঔ',

        // Consonants
        'K' => 'ক',
        'L' => 'খ',
        'M' => 'গ',
        'N' => 'ঘ',
        'O' => 'ঙ',
        'P' => 'চ',
        'Q' => 'ছ',
        'R' => 'জ',
        'S' => 'ঝ',
        'T' => 'ঞ',
        'U' => 'ট',
        'V' => 'ঠ',
        'W' => 'ড',
        'X' => 'ঢ',
        'Y' => 'ণ',
        'Z' => 'ত',
        '_' => 'থ',
        '`' => 'দ',
        'a' => 'ধ',
        'b' => 'ন',
        'c' => 'প',
        'd' => 'ফ',
        'e' => 'ব',
        'f' => 'ভ',
        'g' => 'ম',
        'h' => 'য',
        'i' => 'র',
        'j' => 'ল',
        'k' => 'শ',
        'l' => 'ষ',
        'm' => 'স',
        'n' => 'হ',
        'o' => 'ড়',
        'p' => 'ঢ়',
        'q' => 'য়',
        'r' => 'ৎ',
        's' => 'ং',
        't' => 'ঃ',
        'u' => 'ঁ',

        // Digits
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

        // Vowel Signs (Kars) & Punctuation
        'v' => 'া',
        'w' => 'ি',
        'x' => 'ী',
        'y' => 'ু',
        'z' => 'ু',
        'æ' => 'ু', // SutonnyMJ tall/side u-kar (e.g. gwbiæj -> মনিরুল)
        '“' => 'ু',
        '–' => 'ু',
        '~' => 'ূ',
        'ƒ' => 'ূ',
        '‚' => 'ূ',
        '„' => 'ৃ',
        '…' => 'ৃ',
        '†' => 'ে',
        '‡' => 'ে',
        'ˆ' => 'ৈ',
        '‰' => 'ৈ',
        'Š' => 'ৗ',
        '|' => '।',
        '&' => '্',

        // Phalas, Half-Forms & Conjuncts (SutonnyMJ / Bijoy Classic ANSI)
        '^'        => '্ব',
        '•'        => 'ঙ্',
        '‘'        => '্তু',
        '’'        => '্থ',
        '‹'        => '্ক',
        'Œ'        => '্ক্র',
        '”'        => 'চ্',
        '—'        => '্ত',
        '˜'        => 'দ্',
        '™'        => 'দ্',
        'š'        => 'ন্',
        '›'        => 'ন্',
        'œ'        => '্ন',
        'Ÿ'        => '্ব',
        '¡'        => '্ব',
        '¢'        => '্ভ',
        '£'        => '্ভ্র',
        '¤'        => 'ম্',
        '¥'        => '্ম',
        '¦'        => '্ব',
        '§'        => '্ম',
        '¨'        => '্য',
        '©'        => self::REPH_SENTINEL,
        'ª'        => '্র',
        '«'        => '্র',
        '¬'        => '্ল',
        "\u{00AD}" => '্ল',
        '®'        => 'ষ্',
        '¯'        => 'স্',
        '°'        => 'ক্ক',
        '±'        => 'ক্ট',
        '²'        => 'ক্ষ্ণ',
        '³'        => 'ক্ত',
        '´'        => 'ক্ম',
        'µ'        => 'ক্র',
        '¶'        => 'ক্ষ',
        '·'        => 'ক্স',
        '¸'        => 'গু',
        '¹'        => 'জ্ঞ',
        'º'        => 'গ্দ',
        '»'        => 'গ্ধ',
        '¼'        => 'ঙ্ক',
        '½'        => 'ঙ্গ',
        '¾'        => 'জ্জ',
        '¿'        => '্ত্র',
        'À'        => 'জ্ঝ',
        'Á'        => 'জ্ঞ',
        'Â'        => 'ঞ্চ',
        'Ã'        => 'ঞ্ছ',
        'Ä'        => 'ঞ্জ',
        'Å'        => 'ঞ্ঝ',
        'Æ'        => 'ট্ট',
        'Ç'        => 'ড্ড',
        'È'        => 'ণ্ট',
        'É'        => 'ণ্ঠ',
        'Ê'        => 'ণ্ড',
        'Ë'        => 'ত্ত',
        'Ì'        => 'ত্থ',
        'Í'        => 'ত্ম',
        'Î'        => 'ত্র',
        'Ï'        => 'দ্দ',
        'Ð'        => '-',
        'Ñ'        => '-',
        'Ò'        => '"',
        'Ó'        => '"',
        'Ô'        => "'",
        'Õ'        => "'",
        'Ö'        => '্র',
        '×'        => 'দ্ধ',
        'Ø'        => 'দ্ব',
        'Ù'        => 'দ্ম',
        'Ú'        => 'ন্ঠ',
        'Û'        => 'ন্ড',
        'Ü'        => 'ন্ধ',
        'Ý'        => 'ন্স',
        'Þ'        => 'প্ট',
        'ß'        => 'প্ত',
        'à'        => 'প্প',
        'á'        => 'প্স',
        'â'        => 'ব্জ',
        'ã'        => 'ব্দ',
        'ä'        => 'ব্ধ',
        'å'        => 'ভ্র',
        'ç'        => 'ম্ফ',
        'è'        => '্ন',
        'é'        => 'ল্ক',
        'ê'        => 'ল্গ',
        'ë'        => 'ল্ট',
        'ì'        => 'ল্ড',
        'í'        => 'ল্প',
        'î'        => 'ল্ফ',
        'ï'        => 'শু',
        'ð'        => 'শ্চ',
        'ñ'        => 'শ্ছ',
        'ò'        => 'ষ্ণ',
        'ó'        => 'ষ্ট',
        'ô'        => 'ষ্ঠ',
        'õ'        => 'ষ্ফ',
        'ö'        => 'স্খ',
        '÷'        => 'স্ট',
        'ø'        => 'স্ন',
        'ù'        => 'স্ফ',
        'ú'        => '্প',
        'û'        => 'হু',
        'ü'        => 'হৃ',
        'ý'        => 'হ্ন',
        'þ'        => 'হ্ম',
        'ÿ'        => 'ক্ষ',
    ];

    /** @var array<string, bool> Bengali consonants (banjonborno) */
    private const CONSONANTS = [
        'ক' => true, 'খ' => true, 'গ' => true, 'ঘ' => true, 'ঙ' => true,
        'চ' => true, 'ছ' => true, 'জ' => true, 'ঝ' => true, 'ঞ' => true,
        'ট' => true, 'ঠ' => true, 'ড' => true, 'ঢ' => true, 'ণ' => true,
        'ত' => true, 'থ' => true, 'দ' => true, 'ধ' => true, 'ন' => true,
        'প' => true, 'ফ' => true, 'ব' => true, 'ভ' => true, 'ম' => true,
        'য' => true, 'র' => true, 'ল' => true, 'শ' => true, 'ষ' => true,
        'স' => true, 'হ' => true, 'ড়' => true, 'ঢ়' => true, 'য়' => true,
        'ড়' => true, 'ঢ়' => true, 'য়' => true,
    ];

    /** @var array<string, bool> Pre-base vowel signs that visually precede their cluster in Bijoy */
    private const PRE_KARS = [
        'ি' => true,
        'ে' => true,
        'ৈ' => true,
    ];

    /** @var array<string, bool> Post-base vowel signs */
    private const POST_KARS = [
        'া' => true, 'ী' => true, 'ু' => true, 'ূ' => true,
        'ৃ' => true, 'ো' => true, 'ৌ' => true, 'ৗ' => true,
    ];

    /** @var array<string, bool> Modifiers that attach after base vowel signs */
    private const NUKTA_MARKS = [
        'ং' => true,
        'ঃ' => true,
        'ঁ' => true,
    ];

    /**
     * Check whether a string already contains Unicode Bengali characters.
     */
    public function isUnicodeBengali(?string $text): bool
    {
        if ($text === null || trim($text) === '') {
            return false;
        }

        return preg_match('/[\x{0980}-\x{09FF}]/u', $text) === 1;
    }

    /**
     * Check whether a converted string still contains leftover Bijoy ANSI / Latin control artifacts.
     */
    public function hasLeftoverBijoyArtifacts(?string $text): bool
    {
        if ($text === null || $text === '') {
            return false;
        }

        return preg_match('/[A-Za-z†‡ˆ‰Š‹ŒŽ‘’“”•–—˜™š›œžŸ¡-ÿ\^`~&_\|\\\\]/u', $text) === 1;
    }

    /**
     * Convert a Bijoy Classic ANSI (`SutonnyMJ`) string into clean UTF-8 Unicode Bengali.
     */
    public function convert(?string $input): ?string
    {
        if ($input === null) {
            return null;
        }

        $trimmed = trim($input);
        if ($trimmed === '') {
            return null;
        }

        // Idempotency guard: already Unicode Bengali passes through cleanly
        if ($this->isUnicodeBengali($trimmed)) {
            return $this->normalizeWhitespace($trimmed);
        }

        // Step 1: Normalize raw whitespace and common Bijoy duplicate keystrokes
        $text = preg_replace('/[ \t]+/', ' ', $trimmed) ?? $trimmed;
        $text = strtr($text, self::PRE_MAP);

        // Step 2: Map multi-char ligatures first, then single Bijoy glyphs
        $text = strtr($text, self::MULTI_CHAR_MAP);
        $text = strtr($text, self::GLYPH_MAP);

        // Collapse accidental double halants before reordering
        $text = str_replace(self::HALANT . self::HALANT, self::HALANT, $text);

        // Step 3: Visual-to-logical Unicode reordering (reph + pre-base kars + two-part kars)
        $text = $this->reorderUnicodeText($text);

        // Step 4: Final post-normalization
        $text = str_replace(['অা', self::HALANT . self::HALANT], ['আ', self::HALANT], $text);
        $text = preg_replace('/\s+:/u', ':', $text) ?? $text;
        $text = preg_replace('/:(?=\S)/u', ': ', $text) ?? $text;

        return $this->normalizeWhitespace($text);
    }

    private function reorderUnicodeText(string $text): string
    {
        $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($chars) || empty($chars)) {
            return $text;
        }

        // Pass A: Move Bijoy post-base reph sentinel (`©`) BEFORE the preceding consonant cluster
        $len = count($chars);
        for ($i = 0; $i < $len; $i++) {
            if ($chars[$i] !== self::REPH_SENTINEL) {
                continue;
            }

            $target = $this->findClusterStartBefore($chars, $i);
            array_splice($chars, $i, 1);
            array_splice($chars, $target, 0, ['র', self::HALANT]);
            $len = count($chars);
            $i++;
        }

        // Pass B: Fix `kar + halant + consonant` -> `halant + consonant + kar` (e.g. jo-fola/ro-fola typed after kar)
        $len = count($chars);
        for ($i = 1; $i < $len - 1; $i++) {
            if (
                $chars[$i] === self::HALANT
                && ($this->isKar($chars[$i - 1]) || isset(self::NUKTA_MARKS[$chars[$i - 1]]))
                && $this->isConsonant($chars[$i + 1])
            ) {
                $kar = $chars[$i - 1];
                $chars[$i - 1] = $chars[$i];
                $chars[$i] = $chars[$i + 1];
                $chars[$i + 1] = $kar;
            }
        }

        // Pass C: Move pre-base kars (`ি`, `ে`, `ৈ`) AFTER the full consonant cluster and combine `ে+া`->`ো`, `ে+ৗ`->`ৌ`
        $len = count($chars);
        for ($i = 0; $i < $len - 1; $i++) {
            if (!isset(self::PRE_KARS[$chars[$i]])) {
                continue;
            }

            // Skip if next character is whitespace or not a consonant (standalone kar)
            if (!$this->isConsonant($chars[$i + 1])) {
                continue;
            }

            $preKar = $chars[$i];

            // Walk forward across the entire consonant cluster: C (HALANT C)*
            $end = $i + 1;
            while (
                $end + 2 < $len
                && $chars[$end + 1] === self::HALANT
                && $this->isConsonant($chars[$end + 2])
            ) {
                $end += 2;
            }

            $cluster = array_slice($chars, $i + 1, $end - $i);
            $nextAfterIdx = $end + 1;

            if ($preKar === 'ে' && $nextAfterIdx < $len && $chars[$nextAfterIdx] === 'া') {
                $replacement = array_merge($cluster, ['ো']);
                array_splice($chars, $i, ($nextAfterIdx - $i) + 1, $replacement);
            } elseif ($preKar === 'ে' && $nextAfterIdx < $len && $chars[$nextAfterIdx] === 'ৗ') {
                $replacement = array_merge($cluster, ['ৌ']);
                array_splice($chars, $i, ($nextAfterIdx - $i) + 1, $replacement);
            } else {
                $replacement = array_merge($cluster, [$preKar]);
                array_splice($chars, $i, ($end - $i) + 1, $replacement);
            }

            $len = count($chars);
            $i += count($cluster);
        }

        // Pass D: Ensure anusvara/visarga/chandrabindu (`ং`/`ঃ`/`ঁ`) sit AFTER post-kars
        $len = count($chars);
        for ($i = 0; $i < $len - 1; $i++) {
            if (isset(self::NUKTA_MARKS[$chars[$i]]) && isset(self::POST_KARS[$chars[$i + 1]])) {
                $tmp = $chars[$i];
                $chars[$i] = $chars[$i + 1];
                $chars[$i + 1] = $tmp;
            }
        }

        return implode('', $chars);
    }

    /**
     * Find the start index of the consonant cluster immediately preceding index `$pos` (skipping optional kars).
     *
     * @param  list<string>  $chars
     */
    private function findClusterStartBefore(array $chars, int $pos): int
    {
        $idx = $pos - 1;
        if ($idx < 0) {
            return $pos;
        }

        // Skip trailing post-kar if reph was typed after the vowel sign
        if ($this->isKar($chars[$idx])) {
            $idx--;
        }

        if ($idx < 0 || !$this->isConsonant($chars[$idx])) {
            return $pos;
        }

        while ($idx >= 2 && $chars[$idx - 1] === self::HALANT && $this->isConsonant($chars[$idx - 2])) {
            $idx -= 2;
        }

        // Include preceding pre-kar if present right before the cluster so reph precedes the cluster cleanly
        return $idx;
    }

    private function isConsonant(string $char): bool
    {
        return isset(self::CONSONANTS[$char]);
    }

    private function isKar(string $char): bool
    {
        return isset(self::PRE_KARS[$char]) || isset(self::POST_KARS[$char]);
    }

    private function normalizeWhitespace(string $text): string
    {
        return trim((string) preg_replace('/\s{2,}/u', ' ', $text));
    }
}
