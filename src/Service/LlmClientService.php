<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\BotMood;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class LlmClientService
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly ModerationService $moderationService,
        private readonly LoggerInterface $logger,
        private readonly string $llmApiUrl,
        private readonly string $llmApiKey,
        private readonly string $llmModel,
    ) {
    }

    /**
     * Запрос в режиме покупки (бот — продавец).
     *
     * @param list<array{role: string, content: string}> $messages
     * @return array{ok: bool, reply_text: string, mood: BotMood, new_price: float, deal_broken: bool}
     */
    public function negotiateBuy(
        array $messages,
        float $currentPrice,
        float $minAcceptablePrice,
        float $initialPrice,
    ): array {
        $raw = $this->requestCompletion($messages);

        if ($raw === null) {
            return $this->fallbackResult($currentPrice);
        }

        $parsed = $this->parseJsonResponse($raw);
        if ($parsed === null) {
            $this->logger->warning('LLM returned invalid JSON (buy mode)', ['raw' => mb_substr($raw, 0, 500)]);

            return $this->fallbackResult($currentPrice);
        }

        $mood = BotMood::tryFromSafe($parsed['mood'] ?? null);
        $candidatePrice = is_numeric($parsed['new_price'] ?? null)
            ? (float) $parsed['new_price']
            : $currentPrice;

        $clampedPrice = $this->clampBuyPrice(
            $candidatePrice,
            $currentPrice,
            $minAcceptablePrice,
            $initialPrice,
            $mood,
        );

        return [
            'ok' => true,
            'reply_text' => $this->moderationService->sanitizeBotReply((string) ($parsed['reply_text'] ?? '')),
            'mood' => $mood,
            'new_price' => $clampedPrice,
            'deal_broken' => (bool) ($parsed['deal_broken'] ?? false),
        ];
    }

    /**
     * Запрос в режиме продажи (бот — покупатель).
     *
     * @param list<array{role: string, content: string}> $messages
     * @return array{ok: bool, reply_text: string, mood: BotMood, new_price: float, deal_broken: bool}
     */
    public function negotiateSell(
        array $messages,
        float $currentOffer,
        float $maxAcceptablePrice,
    ): array {
        $raw = $this->requestCompletion($messages);

        if ($raw === null) {
            return $this->fallbackResult($currentOffer);
        }

        $parsed = $this->parseJsonResponse($raw);
        if ($parsed === null) {
            $this->logger->warning('LLM returned invalid JSON (sell mode)', ['raw' => mb_substr($raw, 0, 500)]);

            return $this->fallbackResult($currentOffer);
        }

        $mood = BotMood::tryFromSafe($parsed['mood'] ?? null);
        $candidatePrice = is_numeric($parsed['new_price'] ?? null)
            ? (float) $parsed['new_price']
            : $currentOffer;

        $clampedPrice = $this->clampSellPrice(
            $candidatePrice,
            $currentOffer,
            $maxAcceptablePrice,
            $mood,
        );

        return [
            'ok' => true,
            'reply_text' => $this->moderationService->sanitizeBotReply((string) ($parsed['reply_text'] ?? '')),
            'mood' => $mood,
            'new_price' => $clampedPrice,
            'deal_broken' => (bool) ($parsed['deal_broken'] ?? false),
        ];
    }

    /**
     * Hard Clamping для покупки: нельзя ниже минимума; если бот зол и цена не выросла — +5%.
     */
    public function clampBuyPrice(
        float $proposedPrice,
        float $currentPrice,
        float $minAcceptablePrice,
        float $initialPrice,
        BotMood $mood,
    ): float {
        $price = $proposedPrice;

        if ($mood === BotMood::ANGRY && $price <= $currentPrice) {
            $price = $currentPrice * 1.05;
        }

        if ($price < $minAcceptablePrice) {
            $price = $minAcceptablePrice;
        }

        // Не позволяем цене улететь в абсурдный космос (максимум +50% от стартовой)
        $maxCap = max($initialPrice * 1.5, $minAcceptablePrice);
        if ($price > $maxCap) {
            $price = $maxCap;
        }

        return round($price, 2);
    }

    /**
     * Hard Clamping для продажи: нельзя выше потолка покупателя; если бот зол и ставка не снизилась — -5%.
     */
    public function clampSellPrice(
        float $proposedPrice,
        float $currentOffer,
        float $maxAcceptablePrice,
        BotMood $mood,
    ): float {
        $price = $proposedPrice;

        if ($mood === BotMood::ANGRY && $price >= $currentOffer) {
            $price = $currentOffer * 0.95;
        }

        if ($price > $maxAcceptablePrice) {
            $price = $maxAcceptablePrice;
        }

        if ($price < 1.0) {
            $price = 1.0;
        }

        return round($price, 2);
    }

    /**
     * @param list<array{role: string, content: string}> $messages
     */
    private function requestCompletion(array $messages): ?string
    {
        $payload = [
            'model' => $this->llmModel,
            'temperature' => 0.7,
            'reasoning_effort' => 'none',
            'max_tokens' => 300,
            'response_format' => ['type' => 'json_object'],
            'messages' => $messages,
        ];

        $maxAttempts = 2; // 1 основной запрос + 1 retry при 502/504

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            try {
                $response = $this->httpClient->request('POST', $this->llmApiUrl, [
                    'headers' => [
                        'Authorization' => 'Bearer ' . $this->llmApiKey,
                        'Content-Type' => 'application/json',
                    ],
                    'json' => $payload,
                    'timeout' => 25.0,
                ]);

                $statusCode = $response->getStatusCode();

                if (in_array($statusCode, [502, 504], true) && $attempt < $maxAttempts) {
                    $this->logger->warning('LLM gateway error, retrying...', ['status' => $statusCode]);
                    continue;
                }

                if ($statusCode < 200 || $statusCode >= 300) {
                    $this->logger->error('LLM API HTTP error', [
                        'status' => $statusCode,
                        'body' => mb_substr($response->getContent(false), 0, 500),
                    ]);

                    return null;
                }

                $data = $response->toArray(false);
                $content = $data['choices'][0]['message']['content'] ?? null;

                return is_string($content) ? $content : null;
            } catch (TransportExceptionInterface $e) {
                $this->logger->error('LLM transport/timeout error', [
                    'attempt' => $attempt,
                    'message' => $e->getMessage(),
                ]);

                if ($attempt === $maxAttempts) {
                    return null;
                }
            } catch (\Throwable $e) {
                $this->logger->error('LLM unexpected error', ['message' => $e->getMessage()]);

                return null;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function parseJsonResponse(string $rawContent): ?array
    {
        // 1. Вырезаем возможные теги размышлений Qwen3
        $cleaned = (string) preg_replace('/<think>.*?<\/think>/is', '', $rawContent);
        // 2. Вырезаем markdown-обёртки ```json ... ```
        $cleaned = (string) preg_replace('/^```(?:json)?\s*/im', '', trim($cleaned));$cleaned = (string) preg_replace('/\s*```$/m', '', $cleaned);
        $cleaned = trim($cleaned);

        $decoded = json_decode($cleaned, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        // Резервный поиск первого JSON-объекта в тексте
        if (preg_match('/\{.*\}/s', $cleaned, $matches) === 1) {
            $decoded = json_decode($matches[0], true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return null;
    }

    /**
     * @return array{ok: bool, reply_text: string, mood: BotMood, new_price: float, deal_broken: bool}
     */
    private function fallbackResult(float $unchangedPrice): array
    {
        return [
            'ok' => false,
            'reply_text' => 'Связь прервалась, повтори ещё раз.',
            'mood' => BotMood::NEUTRAL,
            'new_price' => $unchangedPrice,
            'deal_broken' => false,
        ];
    }
}