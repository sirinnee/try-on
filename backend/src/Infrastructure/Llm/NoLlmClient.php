<?php

declare(strict_types=1);

namespace Confirmi\Infrastructure\Llm;

/** Used when no API key is configured: the app then runs on rules only, at zero cost. */
final class NoLlmClient implements LlmClient
{
    public function complete(string $systemPrompt, string $userPrompt): string
    {
        throw new LlmUnavailable('No language model is configured.');
    }

    public function name(): string
    {
        return 'none';
    }
}
