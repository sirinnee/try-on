<?php

declare(strict_types=1);

namespace Confirmi\Domain\Phone;

use Confirmi\Domain\Text\TextNormalizer;

/**
 * A Tunisian phone number: 8 digits, with an optional +216 / 00216 prefix.
 * Mobile numbers start with 2, 4, 5 or 9; landlines with 3 or 7.
 */
final readonly class TunisianPhoneNumber
{
    private function __construct(public string $digits)
    {
    }

    public static function tryFrom(string $raw): ?self
    {
        $digits = (string) preg_replace('/\D+/', '', TextNormalizer::asciiDigits($raw));

        if (str_starts_with($digits, '00216')) {
            $digits = substr($digits, 5);
        } elseif (11 === strlen($digits) && str_starts_with($digits, '216')) {
            $digits = substr($digits, 3);
        }

        if (1 !== preg_match('/^[234579]\d{7}$/', $digits)) {
            return null;
        }

        return new self($digits);
    }

    /**
     * Finds the first valid Tunisian number inside a free-text message.
     */
    public static function findIn(string $text): ?self
    {
        $text = TextNormalizer::asciiDigits($text);
        $pattern = '/(?<!\d)(?:\+?216|00216)?[\s.\-]?(\d{2})[\s.\-]?(\d{3})[\s.\-]?(\d{3})(?!\d)/';

        if (0 === preg_match_all($pattern, $text, $matches, PREG_SET_ORDER)) {
            return null;
        }

        foreach ($matches as $match) {
            $phone = self::tryFrom($match[0]);
            if (null !== $phone) {
                return $phone;
            }
        }

        return null;
    }

    public function isMobile(): bool
    {
        return in_array($this->digits[0], ['2', '4', '5', '9'], true);
    }

    /** International format without "+", as WhatsApp links expect it. */
    public function international(): string
    {
        return '216'.$this->digits;
    }

    public function display(): string
    {
        return sprintf('+216 %s %s %s', substr($this->digits, 0, 2), substr($this->digits, 2, 3), substr($this->digits, 5, 3));
    }
}
