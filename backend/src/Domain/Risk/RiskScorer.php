<?php

declare(strict_types=1);

namespace Confirmi\Domain\Risk;

use Confirmi\Domain\Network\CustomerHistory;
use Confirmi\Domain\Order\ParsedOrder;

/**
 * Scores how likely a cash-on-delivery order is to be refused at the door,
 * from 0 (safe) to 100 (very risky). Every point comes with a reason in French,
 * the language most Tunisian sellers use for their tools.
 *
 * The weights are a transparent starting point. Once enough outcomes are in the
 * network, they can be learned from the data instead of set by hand.
 */
final class RiskScorer
{
    public function assess(ParsedOrder $order, CustomerHistory $history): RiskAssessment
    {
        $reasons = [];

        if (null === $order->phone) {
            $reasons[] = new RiskReason('phone_missing', 35, 'Pas de numéro de téléphone valide');
        } elseif (!$order->phone->isMobile()) {
            $reasons[] = new RiskReason('phone_landline', 10, 'Numéro fixe : impossible de confirmer par WhatsApp');
        }

        if ($history->refused > 0) {
            $points = min(45, 20 * $history->refused);
            $reasons[] = new RiskReason(
                'network_refusals',
                $points,
                sprintf('%d colis refusé%s par ce numéro dans le réseau', $history->refused, $history->refused > 1 ? 's' : ''),
            );
        }

        if ($history->delivered > 0) {
            $points = -min(25, 10 * $history->delivered);
            $reasons[] = new RiskReason(
                'network_deliveries',
                $points,
                sprintf('%d colis déjà accepté%s par ce numéro', $history->delivered, $history->delivered > 1 ? 's' : ''),
            );
        }

        if (null !== $order->phone && $history->isNew()) {
            $reasons[] = new RiskReason('new_customer', 5, 'Nouveau client, aucun historique');
        }

        if ($history->shopsSeen >= 4 && ($history->refusalRate() ?? 0.0) >= 0.5) {
            $reasons[] = new RiskReason('serial_orders', 10, sprintf('Commandes dans %d boutiques, souvent refusées', $history->shopsSeen));
        }

        if (null === $order->governorate) {
            $reasons[] = new RiskReason('governorate_missing', 10, 'Gouvernorat absent');
        }

        if (null === $order->address) {
            $reasons[] = new RiskReason('address_missing', 10, 'Adresse absente ou trop vague');
        }

        if (null === $order->customerName) {
            $reasons[] = new RiskReason('name_missing', 5, 'Nom du client absent');
        }

        if ($order->totalQuantity() >= 5) {
            $reasons[] = new RiskReason('large_quantity', 10, sprintf('Grande quantité (%d articles)', $order->totalQuantity()));
        }

        $score = array_sum(array_map(static fn (RiskReason $r): int => $r->points, $reasons));

        return new RiskAssessment(max(0, min(100, $score)), $reasons);
    }
}
