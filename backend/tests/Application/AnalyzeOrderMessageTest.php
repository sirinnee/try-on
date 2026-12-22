<?php

declare(strict_types=1);

namespace Confirmi\Tests\Application;

use Confirmi\Application\AnalyzeOrderMessage;
use Confirmi\Domain\Confirmation\ConfirmationMessageBuilder;
use Confirmi\Domain\Confirmation\MessageLanguage;
use Confirmi\Domain\Network\DeliveryOutcome;
use Confirmi\Domain\Network\PhoneHasher;
use Confirmi\Domain\Order\CatalogProduct;
use Confirmi\Domain\Order\RuleBasedOrderParser;
use Confirmi\Domain\Phone\TunisianPhoneNumber;
use Confirmi\Domain\Risk\RiskScorer;
use Confirmi\Infrastructure\Llm\LlmClient;
use Confirmi\Infrastructure\Llm\LlmOrderParser;
use Confirmi\Infrastructure\Llm\LlmUnavailable;
use Confirmi\Infrastructure\Persistence\Database;
use Confirmi\Infrastructure\Persistence\PdoRefusalNetwork;
use PHPUnit\Framework\TestCase;

final class AnalyzeOrderMessageTest extends TestCase
{
    private const MESSAGE = "nheb sac k7al, esmi Rim\nadresse: cité el khadra, Tunis\n+216 98 765 432";

    public function testTheFullFlowWithRulesOnly(): void
    {
        $network = new PdoRefusalNetwork(Database::connect('sqlite::memory:'), new PhoneHasher('test-secret-at-least-16'));
        $phone = TunisianPhoneNumber::tryFrom('98765432');
        self::assertNotNull($phone);
        $network->record($phone, DeliveryOutcome::Refused, 'other-shop');
        $network->record($phone, DeliveryOutcome::Refused, 'third-shop');

        $result = $this->analyzer(new RuleBasedOrderParser(), $network)(self::MESSAGE, 'Rim Shop', 8.0, $this->catalog(), MessageLanguage::DarijaLatin);

        self::assertSame('rules', $result['parser']);
        self::assertSame('Rim', $result['order']['customerName']);
        self::assertSame('Tunis', $result['order']['governorate']);
        self::assertSame(2, $result['history']['refused']);
        self::assertSame(2, $result['history']['shopsSeen']);
        self::assertSame('medium', $result['risk']['level']);
        self::assertStringContainsString('53,5 DT', $result['confirmation']['text']);
        self::assertStringContainsString('cité el khadra, Tunis.', $result['confirmation']['text']);
        self::assertStringNotContainsString('Tunis, Tunis', $result['confirmation']['text']);
        self::assertStringStartsWith('https://wa.me/21698765432?text=', (string) $result['confirmation']['whatsappUrl']);
    }

    public function testTheModelCannotInventAPhoneNumber(): void
    {
        $llm = new class implements LlmClient {
            public function complete(string $systemPrompt, string $userPrompt): string
            {
                return '{"customerName": "Rim", "phone": "22 111 222", "governorate": "Tunis", "address": "cité el khadra", "items": [{"name": "Sac à main", "quantity": 1, "size": null, "color": "noir"}], "notes": null}';
            }

            public function name(): string
            {
                return 'fake';
            }
        };

        $result = $this->analyzer(new LlmOrderParser($llm, new RuleBasedOrderParser()))(self::MESSAGE, 'Rim Shop', 8.0, $this->catalog());

        self::assertSame('llm+rules', $result['parser']);
        // The invented number is dropped and the real one, read by the rules, is kept.
        self::assertSame('+216 98 765 432', $result['order']['phone']);
        self::assertSame(45.5, $result['order']['itemsTotal']);
    }

    public function testItFallsBackToRulesWhenTheModelIsDown(): void
    {
        $llm = new class implements LlmClient {
            public function complete(string $systemPrompt, string $userPrompt): string
            {
                throw new LlmUnavailable('quota exceeded');
            }

            public function name(): string
            {
                return 'down';
            }
        };

        $result = $this->analyzer(new LlmOrderParser($llm, new RuleBasedOrderParser()))(self::MESSAGE, 'Rim Shop', 8.0, $this->catalog());

        self::assertSame('Rim', $result['order']['customerName']);
        self::assertSame('Sac à main', $result['order']['items'][0]['name']);
    }

    private function analyzer(\Confirmi\Domain\Order\OrderParser $parser, ?PdoRefusalNetwork $network = null): AnalyzeOrderMessage
    {
        return new AnalyzeOrderMessage(
            $parser,
            $network ?? new PdoRefusalNetwork(Database::connect('sqlite::memory:'), new PhoneHasher('test-secret-at-least-16')),
            new RiskScorer(),
            new ConfirmationMessageBuilder(),
        );
    }

    /** @return list<CatalogProduct> */
    private function catalog(): array
    {
        return [new CatalogProduct('Sac à main', 45.5, ['sac'])];
    }
}
