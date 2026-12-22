<?php

declare(strict_types=1);

namespace Confirmi\Domain\Confirmation;

use Confirmi\Domain\Phone\TunisianPhoneNumber;

final readonly class ConfirmationMessage
{
    public function __construct(
        public string $text,
        public MessageLanguage $language,
        public ?TunisianPhoneNumber $to,
    ) {
    }

    /**
     * A click-to-chat link: the seller opens it and sends the message from her own
     * WhatsApp, so the first version costs nothing per message.
     */
    public function whatsAppUrl(): ?string
    {
        if (null === $this->to || !$this->to->isMobile()) {
            return null;
        }

        return sprintf('https://wa.me/%s?text=%s', $this->to->international(), rawurlencode($this->text));
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'text' => $this->text,
            'language' => $this->language->value,
            'whatsappUrl' => $this->whatsAppUrl(),
        ];
    }
}
