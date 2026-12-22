<?php

declare(strict_types=1);

namespace Confirmi\Tests\Application;

use Confirmi\Application\InvalidCredentials;
use Confirmi\Application\ShopAccounts;
use Confirmi\Domain\Shop\InvalidShopData;
use Confirmi\Infrastructure\Persistence\Database;
use Confirmi\Infrastructure\Persistence\PdoShopRepository;
use PHPUnit\Framework\TestCase;

final class ShopAccountsTest extends TestCase
{
    private ShopAccounts $accounts;
    private \PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = Database::connect('sqlite::memory:');
        $this->accounts = new ShopAccounts(new PdoShopRepository($this->pdo));
    }

    public function testASellerSignsUpThenSignsIn(): void
    {
        $signup = $this->accounts->register(' Amira@Example.com ', 'a-long-password', 'Amira Style');
        self::assertSame('amira@example.com', $signup['shop']->email);
        self::assertSame('Amira Style', $this->accounts->shopForToken($signup['token'])?->name());

        $login = $this->accounts->login('amira@example.com', 'a-long-password');
        self::assertSame($signup['shop']->id, $login['shop']->id);
        self::assertNotSame($signup['token'], $login['token']);
    }

    public function testThePasswordAndTokensAreNeverStoredInClear(): void
    {
        $signup = $this->accounts->register('amira@example.com', 'a-long-password', 'Amira Style');

        $stored = (string) $this->pdo->query('SELECT password_hash FROM shops')?->fetchColumn();
        self::assertNotSame('a-long-password', $stored);
        self::assertTrue(password_verify('a-long-password', $stored));
        self::assertSame(hash('sha256', $signup['token']), $this->pdo->query('SELECT token_hash FROM api_tokens')?->fetchColumn());
    }

    public function testAWrongPasswordIsRefused(): void
    {
        $this->accounts->register('amira@example.com', 'a-long-password', 'Amira Style');

        $this->expectException(InvalidCredentials::class);
        $this->accounts->login('amira@example.com', 'wrong-password');
    }

    public function testAnUnknownEmailGetsTheSameAnswer(): void
    {
        $this->expectException(InvalidCredentials::class);
        $this->accounts->login('nobody@example.com', 'a-long-password');
    }

    public function testAnEmailCanOnlyHaveOneAccount(): void
    {
        $this->accounts->register('amira@example.com', 'a-long-password', 'Amira Style');

        $this->expectException(InvalidShopData::class);
        $this->accounts->register('AMIRA@example.com', 'another-password', 'Copy');
    }

    public function testAShortPasswordIsRefused(): void
    {
        $this->expectException(InvalidShopData::class);
        $this->accounts->register('amira@example.com', 'short', 'Amira Style');
    }

    public function testAfterLogoutTheTokenNoLongerWorks(): void
    {
        $token = $this->accounts->register('amira@example.com', 'a-long-password', 'Amira Style')['token'];
        $this->accounts->logout($token);

        self::assertNull($this->accounts->shopForToken($token));
    }

    public function testAnExpiredTokenNoLongerWorks(): void
    {
        $token = $this->accounts->register('amira@example.com', 'a-long-password', 'Amira Style')['token'];
        $this->pdo->exec("UPDATE api_tokens SET expires_at = '2000-01-01T00:00:00+00:00'");

        self::assertNull($this->accounts->shopForToken($token));
    }
}
