<?php

declare(strict_types=1);

namespace Confirmi\Application;

use Confirmi\Domain\Shop\InvalidShopData;
use Confirmi\Domain\Shop\Shop;
use Confirmi\Domain\Shop\ShopRepository;

/**
 * Sign-up, sign-in and sign-out for sellers. A session is a random token sent
 * as "Authorization: Bearer ...". The server only keeps its SHA-256 hash.
 */
final readonly class ShopAccounts
{
    private const TOKEN_LIFETIME = '+30 days';

    /** A real bcrypt hash of a random string: checked when the email is unknown, so both cases take the same time. */
    private const TIMING_DUMMY_HASH = '$2y$10$0kPkYqBGHV0yJ2uTZ5i2Gej3r7Qm8cRZ2bZ8w1Y0Yl0pX9nC2cX1e';

    public function __construct(private ShopRepository $shops)
    {
    }

    /**
     * @return array{shop: Shop, token: string}
     *
     * @throws InvalidShopData
     */
    public function register(string $email, string $password, string $shopName): array
    {
        $email = $this->normalizeEmail($email);
        if (strlen($password) < 8 || strlen($password) > 200) {
            throw new InvalidShopData('The password must be at least 8 characters long.');
        }
        if (null !== $this->shops->findByEmail($email)) {
            throw new InvalidShopData('An account already exists for this email.');
        }

        $shop = new Shop(Shop::newId(), $email, password_hash($password, PASSWORD_DEFAULT), 'shop');
        $shop->updateSettings($shopName, 7.0, []);
        $this->shops->save($shop);

        return ['shop' => $shop, 'token' => $this->issueToken($shop)];
    }

    /**
     * @return array{shop: Shop, token: string}
     *
     * @throws InvalidCredentials
     */
    public function login(string $email, string $password): array
    {
        $shop = $this->shops->findByEmail(mb_strtolower(trim($email)));

        if (null === $shop) {
            password_verify($password, self::TIMING_DUMMY_HASH);
        }

        if (null === $shop || !$shop->passwordMatches($password)) {
            // Same answer whether the email exists or not, so accounts cannot be discovered.
            throw new InvalidCredentials();
        }

        if ($shop->upgradePasswordIfNeeded($password)) {
            $this->shops->save($shop);
        }

        return ['shop' => $shop, 'token' => $this->issueToken($shop)];
    }

    public function shopForToken(string $token): ?Shop
    {
        if ('' === $token) {
            return null;
        }
        $shopId = $this->shops->shopIdForToken(hash('sha256', $token), new \DateTimeImmutable());

        return null === $shopId ? null : $this->shops->find($shopId);
    }

    public function logout(string $token): void
    {
        $this->shops->revokeToken(hash('sha256', $token));
    }

    private function issueToken(Shop $shop): string
    {
        $token = bin2hex(random_bytes(32));
        $this->shops->storeToken(hash('sha256', $token), $shop->id, new \DateTimeImmutable(self::TOKEN_LIFETIME));

        return $token;
    }

    private function normalizeEmail(string $email): string
    {
        $email = mb_strtolower(trim($email));
        if (false === filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
            throw new InvalidShopData('Please enter a valid email address.');
        }

        return $email;
    }
}
