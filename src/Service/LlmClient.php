<?php

namespace App\Service;

class LlmClient
{
    public function __construct(
        private string $llmApiUrl,
        private string $llmApiKey,
        private string $llmModel,
    ) {}
}
