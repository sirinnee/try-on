<?php

declare(strict_types=1);

namespace Confirmi\Tests\Domain;

use Confirmi\Domain\Geo\Governorate;
use Confirmi\Domain\Order\CatalogProduct;
use Confirmi\Domain\Order\RuleBasedOrderParser;
use PHPUnit\Framework\TestCase;

final class RuleBasedOrderParserTest extends TestCase
{
    private RuleBasedOrderParser $parser;

    /** @var list<CatalogProduct> */
    private array $catalog;

    protected function setUp(): void
    {
        $this->parser = new RuleBasedOrderParser();
        $this->catalog = [
            new CatalogProduct('Robe longue', 79.0, ['robe', 'rouba', 'فستان']),
            new CatalogProduct('Sac à main', 45.5, ['sac', 'sak']),
        ];
    }

    public function testItReadsADarijaOrderInLatinLetters(): void
    {
        $order = $this->parser->parse(
            "Aslema, nheb zouz robe taille M k7al.\nEsmi Amira Ben Salah\nAdresse: route de Gremda km 4, Sfax\n98 123 456",
            $this->catalog,
        );

        self::assertSame('Amira Ben Salah', $order->customerName);
        self::assertSame('98123456', $order->phone?->digits);
        self::assertSame(Governorate::Sfax, $order->governorate);
        self::assertSame('route de Gremda km 4, Sfax', $order->address);
        self::assertCount(1, $order->items);
        self::assertSame('Robe longue', $order->items[0]->name);
        self::assertSame(2, $order->items[0]->quantity);
        self::assertSame('M', $order->items[0]->size);
        self::assertSame('noir', $order->items[0]->color);
        self::assertSame(158.0, $order->itemsTotal());
        self::assertSame([], $order->missingFields());
    }

    public function testItReadsAnOrderInArabicScript(): void
    {
        $order = $this->parser->parse('نحب فستان مقاس L، اسمي سارة، ساكنة في سوسة، ٢٢١٢٣٤٥٦', $this->catalog);

        self::assertSame('22123456', $order->phone?->digits);
        self::assertSame(Governorate::Sousse, $order->governorate);
        self::assertSame('Robe longue', $order->items[0]->name ?? null);
        self::assertSame('L', $order->items[0]->size ?? null);
        // "I live in Sousse" names the governorate but is not a street address.
        self::assertNull($order->address);
        self::assertSame(['address'], $order->missingFields());
    }

    public function testASingleLineMessageKeepsOnlyTheAddressPart(): void
    {
        $order = $this->parser->parse('nheb sac, esmi Hela, cité ennasr 2 Ariana, 50 111 222', $this->catalog);

        self::assertSame(Governorate::Ariana, $order->governorate);
        self::assertSame('cité ennasr 2 Ariana', $order->address);
    }

    public function testThePhoneNumberIsNotReadAsAQuantity(): void
    {
        $order = $this->parser->parse('nheb sac, 55 321 987, Ben Arous', $this->catalog);

        self::assertSame(1, $order->items[0]->quantity ?? null);
        self::assertSame(Governorate::BenArous, $order->governorate);
    }

    public function testItSaysWhatIsMissing(): void
    {
        $order = $this->parser->parse('9adech el prix?', $this->catalog);

        self::assertSame(['customerName', 'phone', 'governorate', 'address', 'items'], $order->missingFields());
    }
}
