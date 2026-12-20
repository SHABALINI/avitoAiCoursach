<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Enum\BotMood;
use App\Service\LlmClientService;
use App\Service\ModerationService;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;

final class LlmClientHardClampingTest extends TestCase
{
    private LlmClientService $client;

    protected function setUp(): void
    {
        $this->client = new LlmClientService(
            new MockHttpClient(),
            new ModerationService(),
            new NullLogger(),
            'https://example.test/v1/chat/completions',
            'test-key',
            'qwen/qwen3-8b',
        );
    }

    public function testBuyModeClampsBelowMinimumAcceptablePrice(): void
    {
        $price = $this->client->clampBuyPrice(
            proposedPrice: 100.0,
            currentPrice: 1000.0,
            minAcceptablePrice: 800.0,
            initialPrice: 1000.0,
            mood: BotMood::FRIENDLY,
        );

        self::assertSame(800.0, $price);
    }

    public function testBuyModeRaisesPriceByFivePercentWhenAngry(): void
    {
        $price = $this->client->clampBuyPrice(
            proposedPrice: 950.0,
            currentPrice: 1000.0,
            minAcceptablePrice: 800.0,
            initialPrice: 1200.0,
            mood: BotMood::ANGRY,
        );

        self::assertSame(1050.0, $price);
    }

    public function testBuyModeCapsAbsurdlyHighPrice(): void
    {
        $price = $this->client->clampBuyPrice(
            proposedPrice: 99999.0,
            currentPrice: 1000.0,
            minAcceptablePrice: 800.0,
            initialPrice: 1000.0,
            mood: BotMood::ANGRY,
        );

        self::assertSame(1500.0, $price);
    }

    public function testSellModeClampsAboveMaxAcceptablePrice(): void
    {
        $offer = $this->client->clampSellPrice(
            proposedPrice: 5000.0,
            currentOffer: 1000.0,
            maxAcceptablePrice: 1250.0,
            mood: BotMood::FRIENDLY,
        );

        self::assertSame(1250.0, $offer);
    }

    public function testSellModeLowersOfferByFivePercentWhenAngry(): void
    {
        $offer = $this->client->clampSellPrice(
            proposedPrice: 1050.0,
            currentOffer: 1000.0,
            maxAcceptablePrice: 1250.0,
            mood: BotMood::ANGRY,
        );

        self::assertSame(950.0, $offer);
    }
}