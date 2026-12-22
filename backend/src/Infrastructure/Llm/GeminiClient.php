<?php

declare(strict_types=1);

namespace Confirmi\Infrastructure\Llm;

use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Google Gemini through its REST API. Google AI Studio gives keys with a free tier,
 * which is enough to start without spending anything.
 */
final readonly class GeminiClient implements LlmClient
{
    public function __construct(
        private HttpClientInterface $http,
        private string $apiKey,
        private string $model = 'gemini-2.5-flash',
    ) {
    }

    public function complete(string $systemPrompt, string $userPrompt): string
    {
        try {
            $response = $this->http->request('POST', sprintf('https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent', $this->model), [
                'headers' => ['x-goog-api-key' => $this->apiKey],
                'json' => [
                    'systemInstruction' => ['parts' => [['text' => $systemPrompt]]],
                    'contents' => [['role' => 'user', 'parts' => [['text' => $userPrompt]]]],
                    'generationConfig' => ['temperature' => 0, 'responseMimeType' => 'application/json'],
                ],
                'timeout' => 20,
            ]);
            /** @var array{candidates?: list<array{content?: array{parts?: list<array{text?: string}>}}>} $data */
            $data = $response->toArray();
        } catch (ExceptionInterface $e) {
            throw new LlmUnavailable('Gemini did not answer: '.$e->getMessage(), 0, $e);
        }

        $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? null;
        if (!is_string($text) || '' === $text) {
            throw new LlmUnavailable('Gemini returned an empty answer.');
        }

        return $text;
    }

    public function name(): string
    {
        return 'gemini:'.$this->model;
    }
}
