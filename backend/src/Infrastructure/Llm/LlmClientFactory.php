<?php

declare(strict_types=1);

namespace Confirmi\Infrastructure\Llm;

use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Picks the model from the environment. With LLM_PROVIDER=none (the default),
 * nothing is sent anywhere and nothing is paid.
 */
final class LlmClientFactory
{
    public static function create(
        HttpClientInterface $http,
        string $provider,
        string $apiKey,
        string $model,
        string $baseUrl,
    ): LlmClient {
        return match ($provider) {
            'gemini' => '' === $apiKey ? new NoLlmClient() : new GeminiClient($http, $apiKey, '' === $model ? 'gemini-2.5-flash' : $model),
            'openai' => new OpenAiCompatibleClient($http, '' === $baseUrl ? 'http://localhost:11434/v1' : $baseUrl, '' === $model ? 'llama3.1' : $model, $apiKey),
            default => new NoLlmClient(),
        };
    }
}
