<?php

declare(strict_types=1);

namespace Confirmi\Domain\Order;

use Confirmi\Domain\Geo\Governorate;
use Confirmi\Domain\Phone\TunisianPhoneNumber;
use Confirmi\Domain\Text\TextNormalizer;

/**
 * Reads an order without any AI model: phone numbers, governorates, quantities,
 * sizes and catalog products are found with rules. It costs nothing to run,
 * and it is the safety net when the language model is off or fails.
 */
final class RuleBasedOrderParser implements OrderParser
{
    /** Quantity words in Darija (Latin and Arabic script) and French. */
    private const QUANTITY_WORDS = [
        'wahed' => 1, 'wehed' => 1, 'wa7ed' => 1, 'un' => 1, 'une' => 1, 'واحد' => 1, 'وحده' => 1,
        'zouz' => 2, 'zoz' => 2, 'zouj' => 2, 'deux' => 2, 'زوز' => 2,
        'thletha' => 3, 'tletha' => 3, 'thlatha' => 3, 'trois' => 3, 'ثلاثه' => 3,
        'arb3a' => 4, 'arba' => 4, 'quatre' => 4, 'اربعه' => 4,
        'khamsa' => 5, '5amsa' => 5, 'cinq' => 5, 'خمسه' => 5,
    ];

    private const NAME_MARKERS = '(?:esmi|ismi|esm|smiti|ana|nom|name|je suis|اسمي|انا)';
    private const ADDRESS_MARKERS = '(?:adresse|adress|address|adr|3onwani|aenwani|onwani|el 3onwen|عنواني|العنوان|ساكن|sakna|sakni|sakin)';

    public function name(): string
    {
        return 'rules';
    }

    public function parse(string $message, array $catalog = []): ParsedOrder
    {
        $phone = TunisianPhoneNumber::findIn($message);
        $governorate = Governorate::findIn($message);

        return new ParsedOrder(
            customerName: $this->findName($message),
            phone: $phone,
            governorate: $governorate,
            address: $this->findAddress($message, $governorate),
            items: $this->findItems($message, $catalog, $phone),
        );
    }

    private function findName(string $message): ?string
    {
        $pattern = '/\b'.self::NAME_MARKERS.'[ \t]*[:\-]?[ \t]*([\p{L}]{2,}(?:[ \t]+[\p{L}]{2,}){0,2})/iu';
        if (1 !== preg_match($pattern, $message, $m)) {
            return null;
        }

        // Stop at words that start the next piece of information.
        $words = preg_split('/\s+/u', trim($m[1])) ?: [];
        $stop = ['w', 'we', 'wa', 'et', 'num', 'numero', 'tel', 'men', 'mn', 'adresse', 'nheb', 'n7eb', 'من', 'و', 'نحب', 'ساكن', 'ساكنه'];
        $kept = [];
        foreach ($words as $word) {
            if (in_array(TextNormalizer::basic($word), $stop, true)) {
                break;
            }
            $kept[] = $word;
        }

        return [] === $kept ? null : mb_convert_case(implode(' ', $kept), MB_CASE_TITLE, 'UTF-8');
    }

    private function findAddress(string $message, ?Governorate $governorate): ?string
    {
        $lines = preg_split('/\R/u', $message) ?: [];

        foreach ($lines as $line) {
            if (1 === preg_match('/\b'.self::ADDRESS_MARKERS.'\p{L}*\s*(?:fi|f|في)?\s*[:\-]?\s*([^،\n]+)/iu', $line, $m)) {
                return $this->cleanAddress($m[1]);
            }
        }

        if (null === $governorate) {
            return null;
        }

        // No marker: keep the part of the message that names the governorate.
        foreach ($lines as $line) {
            if (Governorate::findIn($line) !== $governorate) {
                continue;
            }
            $parts = array_values(array_filter(array_map('trim', preg_split('/[،;,]/u', $line) ?: []), static fn (string $p): bool => '' !== $p));
            foreach ($parts as $i => $part) {
                if (Governorate::findIn($part) !== $governorate) {
                    continue;
                }
                // "route de Gremda km 4, Sfax": the street is in the part before the governorate.
                if ($i > 0 && $this->isOnlyAGovernorate($part)) {
                    return $this->cleanAddress($parts[$i - 1].', '.$part);
                }

                return $this->cleanAddress($part);
            }
        }

        return null;
    }

    private function cleanAddress(string $text): ?string
    {
        // Remove phone numbers, then a few words that say what the line is.
        $text = (string) preg_replace('/(?:\+?216|00216)?[\s.\-]?\d{2}[\s.\-]?\d{3}[\s.\-]?\d{3}/', '', TextNormalizer::asciiDigits($text));
        $text = (string) preg_replace('/^[\s,.;:\-،]+|[\s,.;:\-،]+$/u', '', $text);

        // "Sfax" alone is a governorate, not an address a courier can deliver to.
        if (mb_strlen($text) < 3 || $this->isOnlyAGovernorate($text)) {
            return null;
        }

        return $text;
    }

    private function isOnlyAGovernorate(string $text): bool
    {
        $governorate = Governorate::findIn($text);
        if (null === $governorate) {
            return false;
        }
        $rest = ' '.TextNormalizer::basic($text).' ';
        foreach ($governorate->aliases() as $alias) {
            $rest = str_replace(' '.TextNormalizer::basic($alias).' ', ' ', $rest);
        }

        return '' === trim((string) preg_replace('/\b(?:fi|f|في|ولايه|wileyet|gouvernorat)\b/u', '', $rest));
    }

    /**
     * @param list<CatalogProduct> $catalog
     *
     * @return list<OrderItem>
     */
    private function findItems(string $message, array $catalog, ?TunisianPhoneNumber $phone): array
    {
        // Phone digits must not be read as quantities or sizes.
        $text = TextNormalizer::asciiDigits($message);
        if (null !== $phone) {
            $text = (string) preg_replace('/(?:\+?216|00216)?[\s.\-]?'.implode('[\s.\-]?', str_split($phone->digits, 1)).'/', ' ', $text);
        }

        $normalized = TextNormalizer::basic($text);
        $size = $this->findSize($normalized);
        $color = $this->findColor($normalized);
        $items = [];

        foreach ($catalog as $product) {
            foreach ($product->allNames() as $productName) {
                $needle = TextNormalizer::basic($productName);
                if ('' === $needle || !str_contains(' '.$normalized.' ', ' '.$needle.' ') && !str_contains(' '.$normalized.' ', ' '.$needle.'s ')) {
                    continue;
                }
                $items[] = new OrderItem(
                    name: $product->name,
                    quantity: $this->quantityNear($normalized, $needle),
                    size: $size,
                    color: $color,
                    unitPrice: $product->price,
                );
                break;
            }
        }

        if ([] === $items && [] === $catalog && $this->looksLikeAnOrder($normalized)) {
            $items[] = new OrderItem(name: 'Article', quantity: $this->quantityNear($normalized, null), size: $size, color: $color);
        }

        return $items;
    }

    private function quantityNear(string $normalized, ?string $productName): int
    {
        $window = $normalized;
        if (null !== $productName) {
            $position = mb_strpos($normalized, $productName);
            if (false !== $position) {
                $window = mb_substr($normalized, max(0, $position - 25), 25 + mb_strlen($productName) + 15);
            }
        }

        if (1 === preg_match('/(?:^|\s)x?\s?([1-9])\s?(?:x|pieces?|pcs|hbet|7abet|habet|حبات)?(?:\s|$)/u', $window, $m)) {
            return (int) $m[1];
        }

        foreach (self::QUANTITY_WORDS as $word => $quantity) {
            if (str_contains(' '.$window.' ', ' '.TextNormalizer::basic($word).' ')) {
                return $quantity;
            }
        }

        return 1;
    }

    private function findSize(string $normalized): ?string
    {
        if (1 === preg_match('/\b(?:taille|size|pointure|qyes|9yes|qyas|مقاس|نمره)\s*([a-z]{1,3}|\d{2})\b/u', $normalized, $m)) {
            return strtoupper($m[1]);
        }
        if (1 === preg_match('/\b(xxs|xs|s|m|l|xl|xxl|xxxl)\b/u', $normalized, $m)) {
            return strtoupper($m[1]);
        }

        return null;
    }

    private function findColor(string $normalized): ?string
    {
        $colors = [
            'noir' => 'noir', 'k7al' => 'noir', 'khal' => 'noir', 'كحل' => 'noir', 'اسود' => 'noir',
            'blanc' => 'blanc', 'byedh' => 'blanc', 'abyadh' => 'blanc', 'ابيض' => 'blanc',
            'rouge' => 'rouge', 'a7mar' => 'rouge', 'ahmar' => 'rouge', 'احمر' => 'rouge',
            'bleu' => 'bleu', 'azra9' => 'bleu', 'azraq' => 'bleu', 'ازرق' => 'bleu',
            'vert' => 'vert', 'a5dhar' => 'vert', 'akhdhar' => 'vert', 'اخضر' => 'vert',
            'rose' => 'rose', 'beige' => 'beige', 'gris' => 'gris',
        ];
        foreach ($colors as $word => $color) {
            if (str_contains(' '.$normalized.' ', ' '.TextNormalizer::basic($word).' ')) {
                return $color;
            }
        }

        return null;
    }

    private function looksLikeAnOrder(string $normalized): bool
    {
        return 1 === preg_match('/\b(?:nheb|n7eb|nhab|commande|commander|nkhalles|nekhou|na3mel|nhebb|نحب|كوموند|نطلب)\b/u', $normalized);
    }
}
