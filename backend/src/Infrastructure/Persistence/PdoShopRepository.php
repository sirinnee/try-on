<?php

declare(strict_types=1);

namespace Confirmi\Infrastructure\Persistence;

use Confirmi\Domain\Order\CatalogProduct;
use Confirmi\Domain\Shop\Shop;
use Confirmi\Domain\Shop\ShopRepository;

final readonly class PdoShopRepository implements ShopRepository
{
    public function __construct(private \PDO $pdo)
    {
    }

    public function save(Shop $shop): void
    {
        $values = [
            'id' => $shop->id,
            'hash' => $shop->passwordHash(),
            'name' => $shop->name(),
            'fee' => $shop->deliveryFee(),
            'catalog' => json_encode($shop->toArray()['catalog'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ];

        $exists = $this->pdo->prepare('SELECT 1 FROM shops WHERE id = :id');
        $exists->execute(['id' => $shop->id]);
        if (false !== $exists->fetchColumn()) {
            $this->pdo->prepare('UPDATE shops SET password_hash = :hash, name = :name, delivery_fee = :fee, catalog = :catalog WHERE id = :id')
                ->execute($values);

            return;
        }

        $this->pdo->prepare(
            'INSERT INTO shops (id, email, password_hash, name, delivery_fee, catalog, created_at)
             VALUES (:id, :email, :hash, :name, :fee, :catalog, :created)'
        )->execute($values + ['email' => $shop->email, 'created' => $shop->createdAt->format(DATE_ATOM)]);
    }

    public function find(string $id): ?Shop
    {
        return $this->findBy('id', $id);
    }

    public function findByEmail(string $email): ?Shop
    {
        return $this->findBy('email', $email);
    }

    public function storeToken(string $tokenHash, string $shopId, \DateTimeImmutable $expiresAt): void
    {
        $this->pdo->prepare('INSERT INTO api_tokens (token_hash, shop_id, expires_at) VALUES (:hash, :shop, :expires)')
            ->execute(['hash' => $tokenHash, 'shop' => $shopId, 'expires' => $expiresAt->format(DATE_ATOM)]);
    }

    public function shopIdForToken(string $tokenHash, \DateTimeImmutable $now): ?string
    {
        $statement = $this->pdo->prepare('SELECT shop_id, expires_at FROM api_tokens WHERE token_hash = :hash');
        $statement->execute(['hash' => $tokenHash]);
        /** @var array{shop_id: string, expires_at: string}|false $row */
        $row = $statement->fetch(\PDO::FETCH_ASSOC);

        if (false === $row || new \DateTimeImmutable($row['expires_at']) <= $now) {
            return null;
        }

        return $row['shop_id'];
    }

    public function revokeToken(string $tokenHash): void
    {
        $this->pdo->prepare('DELETE FROM api_tokens WHERE token_hash = :hash')->execute(['hash' => $tokenHash]);
    }

    private function findBy(string $column, string $value): ?Shop
    {
        $statement = $this->pdo->prepare(sprintf('SELECT * FROM shops WHERE %s = :value', 'id' === $column ? 'id' : 'email'));
        $statement->execute(['value' => $value]);
        /** @var array<string, string|float|null>|false $row */
        $row = $statement->fetch(\PDO::FETCH_ASSOC);
        if (false === $row) {
            return null;
        }

        /** @var list<array{name: string, price: float|int, aliases?: list<string>}> $catalog */
        $catalog = json_decode((string) $row['catalog'], true, 8, JSON_THROW_ON_ERROR);

        return new Shop(
            id: (string) $row['id'],
            email: (string) $row['email'],
            passwordHash: (string) $row['password_hash'],
            name: (string) $row['name'],
            deliveryFee: (float) $row['delivery_fee'],
            catalog: array_map(static fn (array $p): CatalogProduct => new CatalogProduct($p['name'], (float) $p['price'], $p['aliases'] ?? []), $catalog),
            createdAt: new \DateTimeImmutable((string) $row['created_at']),
        );
    }
}
