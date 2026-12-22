<?php

declare(strict_types=1);

namespace Confirmi\Domain\Network;

use Confirmi\Domain\Phone\TunisianPhoneNumber;

/**
 * Turns a phone number into a keyed hash (HMAC-SHA256), so shops can share
 * delivery outcomes without ever sharing their customers' numbers.
 * Without the secret key, the hashes cannot be reversed by trying every number.
 */
final readonly class PhoneHasher
{
    public function __construct(private string $secret)
    {
        if (strlen($secret) < 16) {
            throw new \InvalidArgumentException('The phone hash secret must be at least 16 characters long.');
        }
    }

    public function hash(TunisianPhoneNumber $phone): string
    {
        return hash_hmac('sha256', $phone->digits, $this->secret);
    }
}
