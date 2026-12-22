<?php

declare(strict_types=1);

namespace Confirmi\Infrastructure\Llm;

interface LlmClient
{
    /**
     * Sends one prompt and returns the model's text answer.
     *
     * @throws LlmUnavailable when the model cannot answer (no key, network error, quota)
     */
    public function complete(string $systemPrompt, string $userPrompt): string;

    public function name(): string;
}
