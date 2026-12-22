<?php

declare(strict_types=1);

namespace Confirmi\Tests\UI;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Goes through the real HTTP API, with an in-memory database.
 */
final class ApiTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // One kernel for the whole test, so the in-memory database is kept between requests.
        $this->client->disableReboot();
    }

    public function testASellerOnlySeesHerOwnOrders(): void
    {
        $amira = $this->register('amira@example.com', 'Amira Style');
        $this->call('PUT', '/api/shop', $amira, ['name' => 'Amira Style', 'deliveryFee' => 7, 'catalog' => [['name' => 'Robe longue', 'price' => 79, 'aliases' => ['robe']]]]);

        $order = $this->call('POST', '/api/orders', $amira, ['message' => "nheb robe, esmi Rim\nadresse: route de Gremda km 4, Sfax\n98 123 456"]);
        self::assertResponseStatusCodeSame(201);
        self::assertSame('pending', $order['status']);
        self::assertSame(79, $order['order']['itemsTotal']);
        self::assertStringContainsString('Amira Style', $order['confirmation']['text']);

        $order = $this->call('POST', '/api/orders/'.$order['id'].'/reply', $amira, ['reply' => 'ey behi']);
        self::assertSame('confirmed', $order['status']);

        $sana = $this->register('sana@example.com', 'Sana Shop');
        self::assertSame([], $this->call('GET', '/api/orders', $sana));
        $this->call('POST', '/api/orders/'.$order['id'].'/reply', $sana, ['reply' => 'le']);
        self::assertResponseStatusCodeSame(404);

        self::assertCount(1, $this->call('GET', '/api/orders', $amira));
    }

    public function testOrdersNeedASignIn(): void
    {
        $this->call('GET', '/api/orders', null);
        self::assertResponseStatusCodeSame(401);

        $this->call('POST', '/api/orders', str_repeat('a', 64), ['message' => 'nheb robe']);
        self::assertResponseStatusCodeSame(401);
    }

    public function testTheShopSettingsNeverShowThePassword(): void
    {
        $token = $this->register('amira@example.com', 'Amira Style');
        $shop = $this->call('GET', '/api/shop', $token);

        self::assertSame('Amira Style', $shop['name']);
        self::assertArrayNotHasKey('passwordHash', $shop);
        self::assertStringNotContainsString('$2y$', (string) $this->client->getResponse()->getContent());
    }

    private function register(string $email, string $shopName): string
    {
        $response = $this->call('POST', '/api/auth/register', null, ['email' => $email, 'password' => 'a-long-password', 'shopName' => $shopName]);
        self::assertResponseStatusCodeSame(201);

        return $response['token'];
    }

    /**
     * @param array<string, mixed>|null $body
     *
     * @return array<mixed>
     */
    private function call(string $method, string $uri, ?string $token, ?array $body = null): array
    {
        $server = ['CONTENT_TYPE' => 'application/json'];
        if (null !== $token) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer '.$token;
        }
        $this->client->request($method, $uri, server: $server, content: null === $body ? null : json_encode($body, JSON_THROW_ON_ERROR));

        $data = json_decode((string) $this->client->getResponse()->getContent(), true);

        return is_array($data) ? $data : [];
    }
}
