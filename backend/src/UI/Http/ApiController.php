<?php

declare(strict_types=1);

namespace Confirmi\UI\Http;

use Confirmi\Application\InvalidCredentials;
use Confirmi\Application\OrderNotFound;
use Confirmi\Application\ShopAccounts;
use Confirmi\Application\ShopOrders;
use Confirmi\Domain\Confirmation\MessageLanguage;
use Confirmi\Domain\Confirmation\ReplyClassifier;
use Confirmi\Domain\Network\DeliveryOutcome;
use Confirmi\Domain\Order\CatalogProduct;
use Confirmi\Domain\Order\OrderRecord;
use Confirmi\Domain\Shop\InvalidShopData;
use Confirmi\Domain\Shop\Shop;
use Confirmi\Domain\Shop\ShopRepository;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Every route except health, sign-up, sign-in and the reply demo needs
 * "Authorization: Bearer <token>", and only ever sees the signed-in shop's data.
 */
#[Route('/api')]
final readonly class ApiController
{
    public function __construct(
        private ShopAccounts $accounts,
        private ShopRepository $shops,
        private ShopOrders $orders,
    ) {
    }

    #[Route('/health', methods: ['GET'])]
    public function health(): JsonResponse
    {
        return new JsonResponse(['status' => 'ok']);
    }

    /** Body: {"email": "...", "password": "...", "shopName": "..."} */
    #[Route('/auth/register', methods: ['POST'])]
    public function register(Request $request): JsonResponse
    {
        $body = $this->body($request);
        try {
            $session = $this->accounts->register($this->string($body, 'email'), $this->string($body, 'password'), $this->string($body, 'shopName'));
        } catch (InvalidShopData $e) {
            return $this->error($e->getMessage());
        }

        return new JsonResponse(['token' => $session['token'], 'shop' => $session['shop']->toArray()], Response::HTTP_CREATED);
    }

    /** Body: {"email": "...", "password": "..."} */
    #[Route('/auth/login', methods: ['POST'])]
    public function login(Request $request): JsonResponse
    {
        $body = $this->body($request);
        try {
            $session = $this->accounts->login($this->string($body, 'email'), $this->string($body, 'password'));
        } catch (InvalidCredentials $e) {
            return new JsonResponse(['error' => $e->getMessage()], Response::HTTP_UNAUTHORIZED);
        }

        return new JsonResponse(['token' => $session['token'], 'shop' => $session['shop']->toArray()]);
    }

    #[Route('/auth/logout', methods: ['POST'])]
    public function logout(Request $request): JsonResponse
    {
        $this->accounts->logout($this->token($request));

        return new JsonResponse(['loggedOut' => true]);
    }

    #[Route('/shop', methods: ['GET'])]
    public function shop(Request $request): JsonResponse
    {
        $shop = $this->shopOf($request);

        return null === $shop ? $this->unauthorized() : new JsonResponse($shop->toArray());
    }

    /** Body: {"name": "...", "deliveryFee": 7, "catalog": [{"name": "...", "price": 45, "aliases": []}]} */
    #[Route('/shop', methods: ['PUT'])]
    public function updateShop(Request $request): JsonResponse
    {
        $shop = $this->shopOf($request);
        if (null === $shop) {
            return $this->unauthorized();
        }

        $body = $this->body($request);
        try {
            $shop->updateSettings(
                $this->string($body, 'name'),
                is_numeric($body['deliveryFee'] ?? null) ? (float) $body['deliveryFee'] : -1.0,
                $this->catalog($body['catalog'] ?? []),
            );
        } catch (InvalidShopData $e) {
            return $this->error($e->getMessage());
        }
        $this->shops->save($shop);

        return new JsonResponse($shop->toArray());
    }

    #[Route('/orders', methods: ['GET'])]
    public function listOrders(Request $request): JsonResponse
    {
        $shop = $this->shopOf($request);
        if (null === $shop) {
            return $this->unauthorized();
        }

        return new JsonResponse(array_map(static fn (OrderRecord $o): array => $o->toArray(), $this->orders->list($shop->id)));
    }

    /** Body: {"message": "...", "language": "darija_latin" | "darija_arabic" | "fr"} */
    #[Route('/orders', methods: ['POST'])]
    public function receiveOrder(Request $request): JsonResponse
    {
        $shop = $this->shopOf($request);
        if (null === $shop) {
            return $this->unauthorized();
        }

        $body = $this->body($request);
        $message = $this->string($body, 'message');
        if ('' === trim($message) || mb_strlen($message) > 4000) {
            return $this->error('message is required (at most 4000 characters).');
        }
        $language = MessageLanguage::tryFrom($this->string($body, 'language')) ?? MessageLanguage::DarijaLatin;

        return new JsonResponse($this->orders->receive($shop, $message, $language)->toArray(), Response::HTTP_CREATED);
    }

    /** Body: {"reply": "ey behi"} */
    #[Route('/orders/{orderId}/reply', requirements: ['orderId' => '[a-f0-9]{16}'], methods: ['POST'])]
    public function replyToOrder(string $orderId, Request $request): JsonResponse
    {
        $shop = $this->shopOf($request);
        if (null === $shop) {
            return $this->unauthorized();
        }

        $reply = $this->string($this->body($request), 'reply');
        if ('' === trim($reply) || mb_strlen($reply) > 2000) {
            return $this->error('reply is required (at most 2000 characters).');
        }

        try {
            return new JsonResponse($this->orders->reply($shop->id, $orderId, $reply)->toArray());
        } catch (OrderNotFound $e) {
            return new JsonResponse(['error' => $e->getMessage()], Response::HTTP_NOT_FOUND);
        }
    }

    /** Body: {"outcome": "delivered" | "refused"} */
    #[Route('/orders/{orderId}/delivery', requirements: ['orderId' => '[a-f0-9]{16}'], methods: ['POST'])]
    public function orderDelivery(string $orderId, Request $request): JsonResponse
    {
        $shop = $this->shopOf($request);
        if (null === $shop) {
            return $this->unauthorized();
        }

        $outcome = DeliveryOutcome::tryFrom($this->string($this->body($request), 'outcome'));
        if (null === $outcome) {
            return $this->error('outcome must be "delivered" or "refused".');
        }

        try {
            return new JsonResponse($this->orders->delivery($shop->id, $orderId, $outcome)->toArray());
        } catch (OrderNotFound $e) {
            return new JsonResponse(['error' => $e->getMessage()], Response::HTTP_NOT_FOUND);
        } catch (\DomainException $e) {
            return new JsonResponse(['error' => $e->getMessage()], Response::HTTP_CONFLICT);
        }
    }

    /** Public demo of the reply reader. Body: {"reply": "ey behi"} */
    #[Route('/replies/classify', methods: ['POST'])]
    public function classifyReply(Request $request, ReplyClassifier $classifier): JsonResponse
    {
        $reply = $this->string($this->body($request), 'reply');
        if (mb_strlen($reply) > 2000) {
            return $this->error('reply must be at most 2000 characters.');
        }

        return new JsonResponse(['intent' => $classifier->classify($reply)->value]);
    }

    private function shopOf(Request $request): ?Shop
    {
        return $this->accounts->shopForToken($this->token($request));
    }

    private function token(Request $request): string
    {
        $header = (string) $request->headers->get('Authorization', '');

        return 1 === preg_match('/^Bearer\s+([a-f0-9]{64})$/', $header, $m) ? $m[1] : '';
    }

    /** @return array<string, mixed> */
    private function body(Request $request): array
    {
        try {
            $data = json_decode($request->getContent(), true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }

        return is_array($data) ? $data : [];
    }

    /** @param array<string, mixed> $body */
    private function string(array $body, string $key): string
    {
        return is_string($body[$key] ?? null) ? $body[$key] : '';
    }

    /** @return list<CatalogProduct> */
    private function catalog(mixed $rows): array
    {
        if (!is_array($rows)) {
            return [];
        }

        $catalog = [];
        foreach (array_slice($rows, 0, 500) as $row) {
            if (!is_array($row) || !is_string($row['name'] ?? null) || '' === trim($row['name']) || !is_numeric($row['price'] ?? null)) {
                continue;
            }
            $aliases = is_array($row['aliases'] ?? null) ? array_values(array_filter($row['aliases'], 'is_string')) : [];
            $catalog[] = new CatalogProduct(mb_substr(trim($row['name']), 0, 120), (float) $row['price'], array_slice($aliases, 0, 20));
        }

        return $catalog;
    }

    private function unauthorized(): JsonResponse
    {
        return new JsonResponse(['error' => 'Please sign in.'], Response::HTTP_UNAUTHORIZED);
    }

    private function error(string $message): JsonResponse
    {
        return new JsonResponse(['error' => $message], Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
