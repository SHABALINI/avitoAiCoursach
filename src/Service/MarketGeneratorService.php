<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Archetype;
use App\Entity\ChatMessage;
use App\Entity\InventoryItem;
use App\Entity\ItemTemplate;
use App\Entity\MarketLot;
use App\Entity\User;
use App\Enum\BotMood;
use App\Enum\InventoryStatus;
use App\Enum\ItemTier;
use App\Enum\LotStatus;
use Doctrine\ORM\EntityManagerInterface;

final class MarketGeneratorService
{
    /** @var array<string, int> Точный состав 9 слотов рынка */
    private const MARKET_SLOTS = [
        ItemTier::FREE->value => 1,
        ItemTier::CHEAP->value => 2,
        ItemTier::MID->value => 2,
        ItemTier::HIGH->value => 2,
        ItemTier::LUXURY->value => 2,
    ];

    /** @var list<string> Доступные мини-игры для бесплатного лота */
    private const FREE_MINI_GAMES = [
        'timing',   // 1. Тайминг-бар
        'thimbles', // 2. Наперстки
        'sequence', // 3. Повтори последовательность
        'balance',  // 4. Баланс / шкала давления
        'wires',    // 5. Соединение проводов
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly int $marketRefreshCooldownSeconds = 300,
    ) {
    }

    /**
     * Возвращает оставшееся время кулдауна в секундах (0 — можно обновлять).
     */
    public function getCooldownRemaining(User $user): int
    {
        $lastRefresh = $user->getLastMarketRefreshAt();
        if ($lastRefresh === null) {
            return 0;
        }

        $elapsed = time() - $lastRefresh->getTimestamp();

        return max(0, $this->marketRefreshCooldownSeconds - $elapsed);
    }

    /**
     * Генерирует 9 новых лотов для пользователя.
     *
     * @return list<MarketLot>
     */
    public function generateMarket(User $user, bool $ignoreCooldown = false): array
    {
        if (!$ignoreCooldown && $this->getCooldownRemaining($user) > 0) {
            throw new \DomainException(sprintf(
                'Рынок можно обновить через %d сек.',
                $this->getCooldownRemaining($user),
            ));
        }

        $archetypes = $this->em->getRepository(Archetype::class)->findAll();
        if ($archetypes === []) {
            throw new \RuntimeException('В базе нет архетипов. Запустите doctrine:fixtures:load.');
        }

        /** @var list<ItemTemplate> $allTemplates */
        $allTemplates = $this->em->getRepository(ItemTemplate::class)->findAll();
        if ($allTemplates === []) {
            throw new \RuntimeException('В базе нет шаблонов товаров. Запустите doctrine:fixtures:load.');
        }

        $byTier = [];
        foreach ($allTemplates as $template) {
            $byTier[$template->getTier()->value][] = $template;
        }

        $createdLots = [];

        $this->em->wrapInTransaction(function () use ($user, $archetypes, $byTier, &$createdLots): void {
            // 1. Запоминаем мини-игру предыдущего бесплатного лота (даже если он уже был забран)
            $previousFreeGame = null;
            $lastFreeLot = $this->em->getRepository(MarketLot::class)->findOneBy(
                ['user' => $user],
                ['createdAt' => 'DESC', 'id' => 'DESC'],
            );

            $activeLots = $this->em->getRepository(MarketLot::class)->findBy([
                'user' => $user,
                'status' => LotStatus::ACTIVE,
            ]);

            foreach ($activeLots as $oldLot) {
                if ($oldLot->getItemTemplate()->getTier() === ItemTier::FREE && $oldLot->getFreeMiniGame() !== null) {
                    $previousFreeGame = $oldLot->getFreeMiniGame();
                }
                $oldLot->setStatus(LotStatus::ABANDONED);
            }

            // Если активного бесплатного лота не осталось (игрок его уже забрал), ищем последний бесплатный в истории
            if ($previousFreeGame === null && $lastFreeLot !== null) {
                $recentLots = $this->em->getRepository(MarketLot::class)->findBy(
                    ['user' => $user],
                    ['createdAt' => 'DESC', 'id' => 'DESC'],
                    15,
                );
                foreach ($recentLots as $recentLot) {
                    if ($recentLot->getItemTemplate()->getTier() === ItemTier::FREE && $recentLot->getFreeMiniGame() !== null) {
                        $previousFreeGame = $recentLot->getFreeMiniGame();
                        break;
                    }
                }
            }

            // 2. Создаём 9 новых слотов по категориям
            foreach (self::MARKET_SLOTS as $tierValue => $count) {
                $pool = $byTier[$tierValue] ?? [];
                if ($pool === []) {
                    continue;
                }

                shuffle($pool);

                for ($i = 0; $i < $count; $i++) {
                    $template = $pool[$i % count($pool)];
                    $archetype = $archetypes[random_int(0, count($archetypes) - 1)];

                    if ($template->getTier() === ItemTier::FREE) {
                        $initialPrice = 0.0;
                        $minAcceptablePrice = 0.0;
                    } else {
                        $multiplier = random_int(95, 125) / 100.0;
                        $initialPrice = round($template->getBaseMarketPriceFloat() * $multiplier, -1);
                        if ($initialPrice < 50.0) {
                            $initialPrice = round($template->getBaseMarketPriceFloat() * $multiplier, 2);
                        }

                        $discountFactor = 1.0 - ($archetype->getMaxDiscountPercent() / 100.0);
                        $minAcceptablePrice = round($initialPrice * $discountFactor, 2);
                    }

                    $lot = new MarketLot(
                        $user,
                        $template,
                        $archetype,
                        $initialPrice,
                        $minAcceptablePrice,
                    );

                    // Назначаем случайную мини-игру, гарантированно отличающуюся от прошлой
                    if ($template->getTier() === ItemTier::FREE) {
                        $availableGames = array_values(array_filter(
                            self::FREE_MINI_GAMES,
                            static fn (string $g): bool => $g !== $previousFreeGame,
                        ));
                        $chosenGame = $availableGames[random_int(0, count($availableGames) - 1)];
                        $lot->setFreeMiniGame($chosenGame);
                    }

                    $this->em->persist($lot);

                    // Приветственное сообщение продавца для платных лотов
                    if ($template->getTier() !== ItemTier::FREE) {
                        $greeting = new ChatMessage(
                            ChatMessage::SENDER_BOT,
                            sprintf(
                                'Привет! Продаю «%s» за %s ₽. Что интересует?',
                                $template->getTitle(),
                                number_format($initialPrice, 0, '.', ' '),
                            ),
                            marketLot: $lot,
                            priceAfter: $initialPrice,
                            mood: BotMood::NEUTRAL,
                        );
                        $this->em->persist($greeting);
                    }

                    $createdLots[] = $lot;
                }
            }

            $user->setLastMarketRefreshAt(new \DateTimeImmutable());
            $this->em->flush();
        });

        return $createdLots;
    }

    /**
     * Запускает сессию обратного торга (находит случайного ИИ-покупателя для товара со склада).
     */
    public function startSelling(InventoryItem $item): Archetype
    {
        $archetypes = $this->em->getRepository(Archetype::class)->findAll();
        if ($archetypes === []) {
            throw new \RuntimeException('В базе нет архетипов покупателей.');
        }

        $archetype = $archetypes[random_int(0, count($archetypes) - 1)];
        $marketPrice = $item->getItemTemplate()->getBaseMarketPriceFloat();

        if ($marketPrice <= 0.0) {
            $marketPrice = 400.0;
        }

        $initialOfferRatio = random_int(70, 90) / 100.0;
        $initialOffer = round($marketPrice * $initialOfferRatio, -1);
        if ($initialOffer < 50.0) {
            $initialOffer = round($marketPrice * $initialOfferRatio, 2);
        }

        $maxAcceptable = round($marketPrice * (1.0 + ($archetype->getMaxOverpayPercent() / 100.0)), 2);

        $this->em->wrapInTransaction(function () use ($item, $archetype, $initialOffer, $maxAcceptable): void {
            $item->setBuyerArchetype($archetype);
            $item->setBuyerInitialOffer($initialOffer);
            $item->setBuyerCurrentOffer($initialOffer);
            $item->setBuyerMaxAcceptablePrice($maxAcceptable);
            $item->setSellMessagesLeft(15);
            $item->setStatus(InventoryStatus::SELLING);

            foreach ($item->getMessages() as $oldMsg) {
                $this->em->remove($oldMsg);
            }

            $greeting = new ChatMessage(
                ChatMessage::SENDER_BOT,
                sprintf(
                    'Привет! Присматриваюсь к «%s». Готов забрать прямо сейчас за %s ₽. Устроит?',
                    $item->getItemTemplate()->getTitle(),
                    number_format($initialOffer, 0, '.', ' '),
                ),
                inventoryItem: $item,
                priceAfter: $initialOffer,
                mood: BotMood::NEUTRAL,
            );
            $this->em->persist($greeting);

            $this->em->flush();
        });

        return $archetype;
    }
}