<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\ChatMessage;
use App\Entity\InventoryItem;
use App\Entity\MarketLot;
use App\Entity\User;
use App\Enum\BotMood;
use App\Enum\ItemTier;
use App\Enum\LotStatus;
use App\Service\LlmClientService;
use App\Service\MarketGeneratorService;
use App\Service\ModerationService;
use App\Service\PromptBuilderService;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api')]
final class LotApiController extends AbstractController
{
    public function __construct(
        #[Autowire(service: 'limiter.chat_message_limiter')]
        private readonly RateLimiterFactory $chatMessageLimiter,
    ) {
    }

    #[Route('/market/refresh', name: 'api_market_refresh', methods: ['POST'])]
    public function refreshMarket(
        #[CurrentUser] User $user,
        MarketGeneratorService $marketGenerator,
    ): JsonResponse {
        $cooldown = $marketGenerator->getCooldownRemaining($user);
        if ($cooldown > 0) {
            return $this->json([
                'ok' => false,
                'error' => sprintf('Рынок можно обновить через %d сек.', $cooldown),
                'cooldownRemaining' => $cooldown,
            ], Response::HTTP_TOO_MANY_REQUESTS);
        }

        $marketGenerator->generateMarket($user);

        return $this->json(['ok' => true]);
    }

    #[Route('/lot/{id}/claim-free', name: 'api_lot_claim_free', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function claimFree(
        int $id,
        #[CurrentUser] User $user,
        EntityManagerInterface $em,
    ): JsonResponse {
        try {
            $result = $em->wrapInTransaction(function () use ($id, $user, $em): array {
                /** @var MarketLot|null $lot */
                $lot = $em->find(MarketLot::class, $id, LockMode::PESSIMISTIC_WRITE);

                if ($lot === null) {
                    throw new \RuntimeException('Лот не найден.', Response::HTTP_NOT_FOUND);
                }

                if ($lot->getUser()->getId() !== $user->getId()) {
                    throw new \RuntimeException('Доступ запрещён.', Response::HTTP_FORBIDDEN);
                }

                if ($lot->getItemTemplate()->getTier() !== ItemTier::FREE) {
                    throw new \RuntimeException('Этот лот не относится к бесплатной категории.', Response::HTTP_BAD_REQUEST);
                }

                if (!$lot->isActive()) {
                    throw new \RuntimeException('Этот товар уже забран или недоступен.', Response::HTTP_CONFLICT);
                }

                /** @var User $lockedUser */
                $lockedUser = $em->find(User::class, $user->getId(), LockMode::PESSIMISTIC_WRITE);

                $lot->setStatus(LotStatus::BOUGHT);

                $inventoryItem = new InventoryItem($lockedUser, $lot->getItemTemplate(), 0.0);
                $em->persist($inventoryItem);

                $lockedUser->addXp(25);
                $lockedUser->incrementDealsCompleted();
                $lockedUser->incrementFreeItemsClaimed();
                $em->flush();

                return [
                    'balance' => $lockedUser->getBalanceFloat(),
                    'xp' => $lockedUser->getXp(),
                    'level' => $lockedUser->getLevel(),
                    'title' => $lot->getItemTemplate()->getTitle(),
                ];
            });

            return $this->json(['ok' => true] + $result);
        } catch (\RuntimeException $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : Response::HTTP_BAD_REQUEST;

            return $this->json(['ok' => false, 'error' => $e->getMessage()], $code);
        }
    }

    #[Route('/lot/{id}/message', name: 'api_lot_message', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function sendMessage(
        MarketLot $lot,
        Request $request,
        #[CurrentUser] User $user,
        EntityManagerInterface $em,
        ModerationService $moderation,
        PromptBuilderService $promptBuilder,
        LlmClientService $llmClient,
    ): JsonResponse {
        if ($lot->getUser()->getId() !== $user->getId()) {
            return $this->json(['ok' => false, 'error' => 'Доступ запрещён.'], Response::HTTP_FORBIDDEN);
        }

        if (!$lot->isActive()) {
            return $this->json(['ok' => false, 'error' => 'Торг по этому лоту уже завершён.'], Response::HTTP_CONFLICT);
        }

        // Rate Limiting: 20 сообщений в минуту на пользователя
        $limiter = $this->chatMessageLimiter->create('chat_user_' . $user->getId());
        if (!$limiter->consume(1)->isAccepted()) {
            return $this->json([
                'ok' => false,
                'error' => 'Слишком много сообщений. Подождите немного (лимит 20 сообщ./мин).',
            ], Response::HTTP_TOO_MANY_REQUESTS);
        }

        $payload = json_decode($request->getContent(), true);
        $userText = trim((string) ($payload['message'] ?? ''));

        // Pre-filter модерация
        $modCheck = $moderation->checkUserMessage($userText);
        if (!$modCheck['allowed']) {
            if ($modCheck['reason'] === 'empty' || $modCheck['reason'] === 'too_long') {
                return $this->json(['ok' => false, 'error' => $modCheck['systemMessage']], Response::HTTP_BAD_REQUEST);
            }

            $userMsg = new ChatMessage(ChatMessage::SENDER_USER, $userText, marketLot: $lot);
            $em->persist($userMsg);

            $dealBroken = $modCheck['severe'];
            $newPrice = $lot->getCurrentPriceFloat();

            if ($dealBroken) {
                $lot->setStatus(LotStatus::ABANDONED);
            } else {
                // Штраф +15% за попытку Prompt Injection
                $newPrice = round($newPrice * 1.15, 2);
                $lot->setCurrentPrice($newPrice);
                $lot->decrementMessagesLeft();
                if ($lot->getMessagesLeft() <= 0) {
                    $lot->setStatus(LotStatus::ABANDONED);
                    $dealBroken = true;
                }
            }

            $sysMsg = new ChatMessage(
                ChatMessage::SENDER_SYSTEM,
                $modCheck['systemMessage'],
                marketLot: $lot,
                priceAfter: $newPrice,
                mood: BotMood::ANGRY,
            );
            $em->persist($sysMsg);
            $em->flush();

            return $this->json([
                'ok' => true,
                'sender' => ChatMessage::SENDER_SYSTEM,
                'reply' => $modCheck['systemMessage'],
                'mood' => BotMood::ANGRY->value,
                'moodLabel' => BotMood::ANGRY->label(),
                'currentPrice' => $lot->getCurrentPriceFloat(),
                'messagesLeft' => $lot->getMessagesLeft(),
                'status' => $lot->getStatus()->value,
                'dealBroken' => $dealBroken,
            ]);
        }

        // Формируем промпт с текущим состоянием БД + sliding window (до добавления текущего сообщения)
        $llmMessages = $promptBuilder->buildBuyMessages($lot, $userText);

        $llmResult = $llmClient->negotiateBuy(
            $llmMessages,
            $lot->getCurrentPriceFloat(),
            $lot->getMinAcceptablePriceFloat(),
            $lot->getInitialPriceFloat(),
        );

        // Fallback: API недоступно — не меняем цену и не списываем messagesLeft
        if (!$llmResult['ok']) {
            return $this->json([
                'ok' => false,
                'error' => $llmResult['reply_text'],
                'currentPrice' => $lot->getCurrentPriceFloat(),
                'messagesLeft' => $lot->getMessagesLeft(),
            ], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        $userMsg = new ChatMessage(ChatMessage::SENDER_USER, $userText, marketLot: $lot);
        $em->persist($userMsg);

        $lot->setCurrentPrice($llmResult['new_price']);
        $lot->decrementMessagesLeft();

        $dealBroken = $llmResult['deal_broken'] || $lot->getMessagesLeft() <= 0;
        if ($dealBroken) {
            $lot->setStatus(LotStatus::ABANDONED);
        }

        $botMsg = new ChatMessage(
            ChatMessage::SENDER_BOT,
            $llmResult['reply_text'],
            marketLot: $lot,
            priceAfter: $lot->getCurrentPriceFloat(),
            mood: $llmResult['mood'],
        );
        $em->persist($botMsg);

        if ($dealBroken) {
            $reasonText = $llmResult['deal_broken']
                ? 'Продавец разорвал сделку и убрал товар.'
                : 'Закончились сообщения для торга. Сделка закрыта.';
            $em->persist(new ChatMessage(ChatMessage::SENDER_SYSTEM, $reasonText, marketLot: $lot));
        }

        $em->flush();

        return $this->json([
            'ok' => true,
            'sender' => ChatMessage::SENDER_BOT,
            'reply' => $llmResult['reply_text'],
            'mood' => $llmResult['mood']->value,
            'moodLabel' => $llmResult['mood']->label(),
            'currentPrice' => $lot->getCurrentPriceFloat(),
            'messagesLeft' => $lot->getMessagesLeft(),
            'status' => $lot->getStatus()->value,
            'dealBroken' => $dealBroken,
        ]);
    }

    #[Route('/lot/{id}/buy', name: 'api_lot_buy', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function buyLot(
        int $id,
        #[CurrentUser] User $user,
        EntityManagerInterface $em,
    ): JsonResponse {
        try {
            $result = $em->wrapInTransaction(function () use ($id, $user, $em): array {
                /** @var MarketLot|null $lot */
                $lot = $em->find(MarketLot::class, $id, LockMode::PESSIMISTIC_WRITE);

                if ($lot === null) {
                    throw new \RuntimeException('Лот не найден.', Response::HTTP_NOT_FOUND);
                }

                if ($lot->getUser()->getId() !== $user->getId()) {
                    throw new \RuntimeException('Доступ запрещён.', Response::HTTP_FORBIDDEN);
                }

                if (!$lot->isActive()) {
                    throw new \RuntimeException('Лот уже продан или закрыт.', Response::HTTP_CONFLICT);
                }

                /** @var User $lockedUser */
                $lockedUser = $em->find(User::class, $user->getId(), LockMode::PESSIMISTIC_WRITE);
                $price = $lot->getCurrentPriceFloat();

                if ($lockedUser->getBalanceFloat() < $price) {
                    throw new \RuntimeException('Недостаточно средств на балансе.', Response::HTTP_BAD_REQUEST);
                }

                $lockedUser->subtractBalance($price);
                $lockedUser->addXp(20);
                $lockedUser->incrementDealsCompleted();

                $lot->setStatus(LotStatus::BOUGHT);

                $inventoryItem = new InventoryItem($lockedUser, $lot->getItemTemplate(), $price);
                $em->persist($inventoryItem);

                $em->persist(new ChatMessage(
                    ChatMessage::SENDER_SYSTEM,
                    sprintf('Сделка завершена! Вы купили товар за %s ₽.', number_format($price, 2, '.', ' ')),
                    marketLot: $lot,
                    priceAfter: $price,
                    mood: BotMood::FRIENDLY,
                ));

                $em->flush();

                return [
                    'balance' => $lockedUser->getBalanceFloat(),
                    'xp' => $lockedUser->getXp(),
                    'level' => $lockedUser->getLevel(),
                    'status' => $lot->getStatus()->value,
                ];
            });

            return $this->json(['ok' => true] + $result);
        } catch (\RuntimeException $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : Response::HTTP_BAD_REQUEST;

            return $this->json(['ok' => false, 'error' => $e->getMessage()], $code);
        }
    }

    #[Route('/lot/{id}/abandon', name: 'api_lot_abandon', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function abandonLot(
        int $id,
        #[CurrentUser] User $user,
        EntityManagerInterface $em,
    ): JsonResponse {
        try {
            $em->wrapInTransaction(function () use ($id, $user, $em): void {
                /** @var MarketLot|null $lot */
                $lot = $em->find(MarketLot::class, $id, LockMode::PESSIMISTIC_WRITE);

                if ($lot === null) {
                    throw new \RuntimeException('Лот не найден.', Response::HTTP_NOT_FOUND);
                }

                if ($lot->getUser()->getId() !== $user->getId()) {
                    throw new \RuntimeException('Доступ запрещён.', Response::HTTP_FORBIDDEN);
                }

                if (!$lot->isActive()) {
                    throw new \RuntimeException('Лот уже закрыт.', Response::HTTP_CONFLICT);
                }

                $lot->setStatus(LotStatus::ABANDONED);

                $em->persist(new ChatMessage(
                    ChatMessage::SENDER_SYSTEM,
                    'Вы отказались от покупки. Лот удалён с активного рынка.',
                    marketLot: $lot,
                ));

                $em->flush();
            });

            return $this->json(['ok' => true, 'status' => LotStatus::ABANDONED->value]);
        } catch (\RuntimeException $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : Response::HTTP_BAD_REQUEST;

            return $this->json(['ok' => false, 'error' => $e->getMessage()], $code);
        }
    }
}