<?php

declare(strict_types=1);

namespace Confirmi\Domain\Text;

/**
 * Normalizes the way Tunisian customers write: Darija in Latin letters
 * ("Arabizi", where digits stand for letters), Darija in Arabic script,
 * and French. The output is only used for matching, never shown to people.
 */
final class TextNormalizer
{
    private const ARABIC_INDIC_DIGITS = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
    ];

    /** Arabizi digits that stand for Arabic letters, mapped to a Latin approximation. */
    private const ARABIZI_LETTERS = [
        '3' => 'a', // ع
        '7' => 'h', // ح
        '9' => 'q', // ق
        '5' => 'kh', // خ
        '2' => 'a', // ء
        '8' => 'gh', // غ
    ];

    /** Converts Arabic-Indic digits to ASCII digits, keeping everything else. */
    public static function asciiDigits(string $text): string
    {
        return strtr($text, self::ARABIC_INDIC_DIGITS);
    }

    /**
     * Lowercases, removes French accents and Arabic diacritics, and squeezes spaces.
     * Digits are kept, so phone numbers and quantities survive.
     */
    public static function basic(string $text): string
    {
        $text = self::asciiDigits($text);
        $text = mb_strtolower($text, 'UTF-8');
        $text = strtr($text, [
            'à' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c',
            'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه', 'ى' => 'ي',
        ]);
        // Arabic diacritics (harakat) and tatweel.
        $text = (string) preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', $text);
        $text = (string) preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $text);

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * Like basic(), and also turns Arabizi digits inside words into letters,
     * so that "na3am" and "naam" or "9a3ed" and "qaaed" compare equal.
     * Standalone numbers ("2", "38") are left untouched.
     */
    public static function forMatching(string $text): string
    {
        $text = self::basic($text);

        return (string) preg_replace_callback(
            '/\b(?=\w*\p{L})[\p{L}\p{N}]+\b/u',
            static fn (array $m): string => strtr($m[0], self::ARABIZI_LETTERS),
            $text,
        );
    }

    /** @return list<string> */
    public static function tokens(string $text): array
    {
        $normalized = self::forMatching($text);

        return '' === $normalized ? [] : explode(' ', $normalized);
    }
}
