<?php

declare(strict_types=1);

namespace Akked\UI\Http;

use Akked\Application\AnalyzeOrderMessage;
use Akked\Application\RecordDeliveryOutcome;
use Akked\Domain\Confirmation\MessageLanguage;
use Akked\Domain\Confirmation\ReplyClassifier;
use Akked\Domain\Order\CatalogProduct;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api')]
final class ApiController
{
    #[Route('/health', methods: ['GET'])]
    public function health(): JsonResponse
    {
        return new JsonResponse(['status' => 'ok']);
    }

    /**
     * Body: {"message": "...", "shop": {"name": "...", "deliveryFee": 7}, "catalog": [{"name": "...", "price": 45, "aliases": []}], "language": "darija_latin"}
     */
    #[Route('/orders/analyze', methods: ['POST'])]
    public function analyze(Request $request, AnalyzeOrderMessage $analyze): JsonResponse
    {
        $body = $this->body($request);
        $message = $body['message'] ?? null;
        if (!is_string($message) || '' === trim($message) || mb_strlen($message) > 4000) {
            return $this->error('message is required (at most 4000 characters).');
        }

        $shop = is_array($body['shop'] ?? null) ? $body['shop'] : [];
        $language = MessageLanguage::tryFrom(is_string($body['language'] ?? null) ? $body['language'] : '') ?? MessageLanguage::DarijaLatin;

        return new JsonResponse($analyze(
            $message,
            is_string($shop['name'] ?? null) && '' !== $shop['name'] ? $shop['name'] : 'notre boutique',
            is_numeric($shop['deliveryFee'] ?? null) ? (float) $shop['deliveryFee'] : 0.0,
            $this->catalog($body['catalog'] ?? []),
            $language,
        ));
    }

    /** Body: {"reply": "ey behi"} */
    #[Route('/replies/classify', methods: ['POST'])]
    public function classifyReply(Request $request, ReplyClassifier $classifier): JsonResponse
    {
        $reply = $this->body($request)['reply'] ?? null;
        if (!is_string($reply) || mb_strlen($reply) > 2000) {
            return $this->error('reply is required (at most 2000 characters).');
        }

        return new JsonResponse(['intent' => $classifier->classify($reply)->value]);
    }

    /** Body: {"phone": "+216 98 123 456", "outcome": "refused", "shopId": "my-shop"} */
    #[Route('/outcomes', methods: ['POST'])]
    public function recordOutcome(Request $request, RecordDeliveryOutcome $record): JsonResponse
    {
        $body = $this->body($request);
        try {
            $record(
                is_string($body['phone'] ?? null) ? $body['phone'] : '',
                is_string($body['outcome'] ?? null) ? $body['outcome'] : '',
                is_string($body['shopId'] ?? null) && '' !== $body['shopId'] ? mb_substr($body['shopId'], 0, 64) : 'default',
            );
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage());
        }

        return new JsonResponse(['recorded' => true], Response::HTTP_CREATED);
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

    /** @return list<CatalogProduct> */
    private function catalog(mixed $rows): array
    {
        if (!is_array($rows)) {
            return [];
        }

        $catalog = [];
        foreach (array_slice($rows, 0, 200) as $row) {
            if (!is_array($row) || !is_string($row['name'] ?? null) || !is_numeric($row['price'] ?? null)) {
                continue;
            }
            $aliases = is_array($row['aliases'] ?? null) ? array_values(array_filter($row['aliases'], 'is_string')) : [];
            $catalog[] = new CatalogProduct($row['name'], (float) $row['price'], $aliases);
        }

        return $catalog;
    }

    private function error(string $message): JsonResponse
    {
        return new JsonResponse(['error' => $message], Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
