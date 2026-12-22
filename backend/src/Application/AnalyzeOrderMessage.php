<?php

declare(strict_types=1);

namespace Akked\Application;

use Akked\Domain\Confirmation\ConfirmationMessageBuilder;
use Akked\Domain\Confirmation\MessageLanguage;
use Akked\Domain\Network\CustomerHistory;
use Akked\Domain\Network\RefusalNetwork;
use Akked\Domain\Order\CatalogProduct;
use Akked\Domain\Order\OrderParser;
use Akked\Domain\Risk\RiskScorer;

/**
 * The main flow: a customer's message comes in, and the seller gets back
 * a clean order, a refusal risk with its reasons, and a confirmation message
 * ready to send on WhatsApp.
 */
final readonly class AnalyzeOrderMessage
{
    public function __construct(
        private OrderParser $parser,
        private RefusalNetwork $network,
        private RiskScorer $scorer,
        private ConfirmationMessageBuilder $messages,
    ) {
    }

    /**
     * @param list<CatalogProduct> $catalog
     *
     * @return array<string, mixed>
     */
    public function __invoke(
        string $message,
        string $shopName,
        float $deliveryFee,
        array $catalog = [],
        MessageLanguage $language = MessageLanguage::DarijaLatin,
    ): array {
        $order = $this->parser->parse($message, $catalog);
        $history = null === $order->phone ? CustomerHistory::unknown() : $this->network->historyOf($order->phone);
        $risk = $this->scorer->assess($order, $history);
        $confirmation = $this->messages->build($order, $shopName, $deliveryFee, $language);

        return [
            'order' => $order->toArray(),
            'history' => $history->toArray(),
            'risk' => $risk->toArray(),
            'confirmation' => $confirmation->toArray(),
            'parser' => $this->parser->name(),
        ];
    }
}
