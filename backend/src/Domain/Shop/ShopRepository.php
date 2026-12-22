<?php

declare(strict_types=1);

namespace Confirmi\Domain\Shop;

interface ShopRepository
{
    public function save(Shop $shop): void;

    public function find(string $id): ?Shop;

    public function findByEmail(string $email): ?Shop;

    /** Keeps only the token's hash, so a stolen database cannot be used to sign in. */
    public function storeToken(string $tokenHash, string $shopId, \DateTimeImmutable $expiresAt): void;

    public function shopIdForToken(string $tokenHash, \DateTimeImmutable $now): ?string;

    public function revokeToken(string $tokenHash): void;
}
