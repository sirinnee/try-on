<?php

declare(strict_types=1);

namespace Confirmi\Infrastructure\Llm;

use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Any server that speaks the OpenAI chat completions format: a local model
 * through Ollama (free, runs on your own computer), Groq, OpenRouter or OpenAI.
 */
final readonly class OpenAiCompatibleClient implements LlmClient
{
    public function __construct(
        private HttpClientInterface $http,
        private string $baseUrl,
        private string $model,
        private string $apiKey = '',
    ) {
    }

    public function complete(string $systemPrompt, string $userPrompt): string
    {
        try {
            $response = $this->http->request('POST', rtrim($this->baseUrl, '/').'/chat/completions', [
                'headers' => '' === $this->apiKey ? [] : ['Authorization' => 'Bearer '.$this->apiKey],
                'json' => [
                    'model' => $this->model,
                    'temperature' => 0,
                    'response_format' => ['type' => 'json_object'],
                    'messages' => [
                        ['role' => 'system', 'content' => $systemPrompt],
                        ['role' => 'user', 'content' => $userPrompt],
                    ],
                ],
                'timeout' => 30,
            ]);
            /** @var array{choices?: list<array{message?: array{content?: string}}>} $data */
            $data = $response->toArray();
        } catch (ExceptionInterface $e) {
            throw new LlmUnavailable('The model server did not answer: '.$e->getMessage(), 0, $e);
        }

        $text = $data['choices'][0]['message']['content'] ?? null;
        if (!is_string($text) || '' === $text) {
            throw new LlmUnavailable('The model returned an empty answer.');
        }

        return $text;
    }

    public function name(): string
    {
        return 'openai-compatible:'.$this->model;
    }
}
