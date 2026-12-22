<?php

declare(strict_types=1);

namespace Confirmi\Domain\Confirmation;

use Confirmi\Domain\Geo\Governorate;
use Confirmi\Domain\Order\OrderItem;
use Confirmi\Domain\Order\ParsedOrder;

/**
 * Writes the message that asks the customer to confirm, in the customer's language.
 * The reply words it asks for ("ey" / "le") are the ones the ReplyClassifier knows best.
 */
final class ConfirmationMessageBuilder
{
    public function build(ParsedOrder $order, string $shopName, float $deliveryFee, MessageLanguage $language): ConfirmationMessage
    {
        $items = implode(', ', array_map(fn (OrderItem $i): string => $this->describe($i), $order->items));
        $itemsTotal = $order->itemsTotal();
        $total = null === $itemsTotal ? null : $itemsTotal + $deliveryFee;
        $governorate = null !== $order->address && Governorate::findIn($order->address) === $order->governorate ? null : $order->governorate?->value;
        $address = trim(implode(', ', array_filter([$order->address, $governorate])));
        $name = $order->customerName;

        $text = match ($language) {
            MessageLanguage::DarijaLatin => $this->darijaLatin($name, $shopName, $items, $total, $address),
            MessageLanguage::DarijaArabic => $this->darijaArabic($name, $shopName, $items, $total, $address),
            MessageLanguage::French => $this->french($name, $shopName, $items, $total, $address),
        };

        return new ConfirmationMessage($text, $language, $order->phone);
    }

    private function describe(OrderItem $item): string
    {
        $details = array_filter([$item->size, $item->color]);

        return sprintf('%d x %s%s', $item->quantity, $item->name, [] === $details ? '' : ' ('.implode(', ', $details).')');
    }

    private function price(?float $total): string
    {
        return null === $total ? '' : rtrim(rtrim(number_format($total, 3, ',', ' '), '0'), ',').' DT';
    }

    private function darijaLatin(?string $name, string $shop, string $items, ?float $total, string $address): string
    {
        $lines = [sprintf('Aslema%s, m3ak %s.', null === $name ? '' : ' '.$name, $shop)];
        if ('' !== $items) {
            $lines[] = 'El commande mte3ek: '.$items.'.';
        }
        if (null !== $total) {
            $lines[] = 'El prix b el livraison: '.$this->price($total).'.';
        }
        if ('' !== $address) {
            $lines[] = 'El adresse: '.$address.'.';
        }
        $lines[] = 'T2confirmi el commande? Jaweb b "ey" walla "le". Ya3tik essa7a!';

        return implode("\n", $lines);
    }

    private function darijaArabic(?string $name, string $shop, string $items, ?float $total, string $address): string
    {
        $lines = [sprintf('عسلامة%s، معاك %s.', null === $name ? '' : ' '.$name, $shop)];
        if ('' !== $items) {
            $lines[] = 'الكوموند متاعك: '.$items.'.';
        }
        if (null !== $total) {
            $lines[] = 'السوم بالليفريزون: '.$this->price($total).'.';
        }
        if ('' !== $address) {
            $lines[] = 'العنوان: '.$address.'.';
        }
        $lines[] = 'تأكد الكوموند؟ جاوب بـ "ايه" ولا "لا". يعطيك الصحة!';

        return implode("\n", $lines);
    }

    private function french(?string $name, string $shop, string $items, ?float $total, string $address): string
    {
        $lines = [sprintf('Bonjour%s, ici %s.', null === $name ? '' : ' '.$name, $shop)];
        if ('' !== $items) {
            $lines[] = 'Votre commande : '.$items.'.';
        }
        if (null !== $total) {
            $lines[] = 'Total avec livraison : '.$this->price($total).'.';
        }
        if ('' !== $address) {
            $lines[] = 'Adresse : '.$address.'.';
        }
        $lines[] = 'Confirmez-vous la commande ? Répondez "oui" ou "non". Merci !';

        return implode("\n", $lines);
    }
}
