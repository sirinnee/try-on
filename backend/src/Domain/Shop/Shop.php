<?php

declare(strict_types=1);

namespace Confirmi\Domain\Shop;

use Confirmi\Domain\Order\CatalogProduct;

/**
 * A seller's account: her shop's name, delivery fee and catalog.
 * The password is only ever kept as a hash (password_hash, bcrypt or argon2).
 */
final class Shop
{
    /**
     * @param list<CatalogProduct> $catalog
     */
    public function __construct(
        public readonly string $id,
        public readonly string $email,
        private string $passwordHash,
        private string $name,
        private float $deliveryFee = 7.0,
        private array $catalog = [],
        public readonly \DateTimeImmutable $createdAt = new \DateTimeImmutable(),
    ) {
    }

    public static function newId(): string
    {
        return bin2hex(random_bytes(8));
    }

    public function name(): string
    {
        return $this->name;
    }

    public function deliveryFee(): float
    {
        return $this->deliveryFee;
    }

    /** @return list<CatalogProduct> */
    public function catalog(): array
    {
        return $this->catalog;
    }

    public function passwordHash(): string
    {
        return $this->passwordHash;
    }

    public function passwordMatches(string $password): bool
    {
        return password_verify($password, $this->passwordHash);
    }

    /** Re-hashes the password when PHP's default algorithm got stronger. */
    public function upgradePasswordIfNeeded(string $password): bool
    {
        if (!password_needs_rehash($this->passwordHash, PASSWORD_DEFAULT)) {
            return false;
        }
        $this->passwordHash = password_hash($password, PASSWORD_DEFAULT);

        return true;
    }

    /**
     * @param list<CatalogProduct> $catalog
     */
    public function updateSettings(string $name, float $deliveryFee, array $catalog): void
    {
        $name = trim($name);
        if ('' === $name || mb_strlen($name) > 80) {
            throw new InvalidShopData('The shop name must be between 1 and 80 characters.');
        }
        if ($deliveryFee < 0 || $deliveryFee > 1000) {
            throw new InvalidShopData('The delivery fee must be between 0 and 1000 DT.');
        }
        if (count($catalog) > 500) {
            throw new InvalidShopData('A catalog can hold at most 500 products.');
        }

        $this->name = $name;
        $this->deliveryFee = round($deliveryFee, 3);
        $this->catalog = $catalog;
    }

    /** @return array<string, mixed> what the seller's screen may see (never the password hash) */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'email' => $this->email,
            'name' => $this->name,
            'deliveryFee' => $this->deliveryFee,
            'catalog' => array_map(static fn (CatalogProduct $p): array => ['name' => $p->name, 'price' => $p->price, 'aliases' => $p->aliases], $this->catalog),
        ];
    }
}
