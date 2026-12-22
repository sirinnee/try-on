<?php

declare(strict_types=1);

namespace Confirmi\Infrastructure\Llm;

use Confirmi\Domain\Geo\Governorate;
use Confirmi\Domain\Order\CatalogProduct;
use Confirmi\Domain\Order\OrderItem;
use Confirmi\Domain\Order\OrderParser;
use Confirmi\Domain\Order\ParsedOrder;
use Confirmi\Domain\Phone\TunisianPhoneNumber;
use Confirmi\Domain\Text\TextNormalizer;

/**
 * Hybrid reader: the language model understands free Darija, and every value it
 * returns is checked by the domain rules before it is trusted.
 *  - A phone number is kept only if its digits really appear in the message (no invented numbers).
 *  - A governorate must be one of the 24.
 *  - Prices come from the shop's catalog, never from the model.
 * Whatever the model misses or gets wrong is filled in by the rule-based reader.
 * If the model is down, the rule-based reading is returned alone.
 */
final readonly class LlmOrderParser implements OrderParser
{
    private const SYSTEM_PROMPT = <<<'PROMPT'
        You read orders sent to Tunisian online shops on Instagram, Facebook or WhatsApp.
        Messages are in Tunisian Darija (Latin letters with digits like 3, 7, 9, 5, or Arabic script), French, or a mix.
        Extract the order. Answer with JSON only, using exactly this shape:
        {"customerName": string|null, "phone": string|null, "governorate": string|null, "address": string|null,
         "items": [{"name": string, "quantity": integer, "size": string|null, "color": string|null}], "notes": string|null}
        Rules:
        - Copy the phone number exactly as written. Never invent one.
        - governorate is one of the 24 Tunisian governorates, written in French (for example "Sfax", "Ben Arous", "Sidi Bouzid").
        - address is the street, city or landmark, without the governorate.
        - When a catalog is given, use the catalog product name for each item.
        - Use null when the message does not say.
        PROMPT;

    public function __construct(
        private LlmClient $llm,
        private OrderParser $fallback,
    ) {
    }

    public function name(): string
    {
        return 'none' === $this->llm->name() ? $this->fallback->name() : 'llm+'.$this->fallback->name();
    }

    public function parse(string $message, array $catalog = []): ParsedOrder
    {
        $byRules = $this->fallback->parse($message, $catalog);

        try {
            $answer = $this->llm->complete(self::SYSTEM_PROMPT, $this->userPrompt($message, $catalog));
            $byModel = $this->fromAnswer($answer, $message, $catalog);
        } catch (LlmUnavailable|\JsonException) {
            return $byRules;
        }

        return $byModel->completedWith($byRules);
    }

    /**
     * @param list<CatalogProduct> $catalog
     */
    private function userPrompt(string $message, array $catalog): string
    {
        $products = array_map(static fn (CatalogProduct $p): string => '- '.implode(' / ', $p->allNames()), $catalog);

        return ([] === $products ? '' : "Catalog:\n".implode("\n", $products)."\n\n")."Message:\n".$message;
    }

    /**
     * @param list<CatalogProduct> $catalog
     *
     * @throws \JsonException
     */
    private function fromAnswer(string $answer, string $message, array $catalog): ParsedOrder
    {
        $json = trim($answer);
        if (1 === preg_match('/\{.*\}/s', $json, $m)) {
            $json = $m[0];
        }
        /** @var array<string, mixed> $data */
        $data = json_decode($json, true, 16, JSON_THROW_ON_ERROR);

        return new ParsedOrder(
            customerName: $this->string($data['customerName'] ?? null),
            phone: $this->trustedPhone($data['phone'] ?? null, $message),
            governorate: $this->governorate($data['governorate'] ?? null),
            address: $this->string($data['address'] ?? null),
            items: $this->items($data['items'] ?? [], $catalog),
            notes: $this->string($data['notes'] ?? null),
        );
    }

    private function string(mixed $value): ?string
    {
        return is_string($value) && '' !== trim($value) ? trim($value) : null;
    }

    private function trustedPhone(mixed $value, string $message): ?TunisianPhoneNumber
    {
        $phone = is_string($value) ? TunisianPhoneNumber::tryFrom($value) : null;
        if (null === $phone) {
            return null;
        }
        $messageDigits = (string) preg_replace('/\D+/', '', TextNormalizer::asciiDigits($message));

        return str_contains($messageDigits, $phone->digits) ? $phone : null;
    }

    private function governorate(mixed $value): ?Governorate
    {
        if (!is_string($value)) {
            return null;
        }

        return Governorate::tryFrom($value) ?? Governorate::findIn($value);
    }

    /**
     * @param list<CatalogProduct> $catalog
     *
     * @return list<OrderItem>
     */
    private function items(mixed $value, array $catalog): array
    {
        if (!is_array($value)) {
            return [];
        }

        $items = [];
        foreach ($value as $row) {
            if (!is_array($row) || !is_string($row['name'] ?? null)) {
                continue;
            }
            $product = $this->findProduct($row['name'], $catalog);
            $quantity = is_int($row['quantity'] ?? null) ? $row['quantity'] : 1;
            $items[] = new OrderItem(
                name: $product?->name ?? $row['name'],
                quantity: max(1, min(50, $quantity)),
                size: $this->string($row['size'] ?? null),
                color: $this->string($row['color'] ?? null),
                unitPrice: $product?->price,
            );
        }

        return $items;
    }

    /**
     * @param list<CatalogProduct> $catalog
     */
    private function findProduct(string $name, array $catalog): ?CatalogProduct
    {
        $needle = TextNormalizer::basic($name);
        foreach ($catalog as $product) {
            foreach ($product->allNames() as $candidate) {
                if (TextNormalizer::basic($candidate) === $needle) {
                    return $product;
                }
            }
        }

        return null;
    }
}
