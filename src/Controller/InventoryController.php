<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\ChatMessage;
use App\Entity\InventoryItem;
use App\Entity\User;
use App\Enum\BotMood;
use App\Enum\InventoryStatus;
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

final class InventoryController extends AbstractController
{
    public function __construct(
        #[Autowire(service: 'limiter.chat_message_limiter')]
        private readonly RateLimiterFactory $chatMessageLimiter,
    ) {
    }

    #[Route('/inventory', name: 'app_inventory', methods: ['GET'])]
    public function index(
        #[CurrentUser] User $user,
        EntityManagerInterface $em,
    ): Response {
        $items = $em->getRepository(InventoryItem::class)->findBy(
            ['user' => $user],
            ['boughtAt' => 'DESC', 'id' => 'DESC'],
        );

        return $this->render('inventory/index.html.twig', [
            'items' => $items,
        ]);
    }

    #[Route('/inventory/{id}/sell', name: 'app_inventory_sell', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function sellPage(
        InventoryItem $item,
        #[CurrentUser] User $user,
    ): Response {
        if ($item->getUser()->getId() !== $user->getId()) {
            throw $this->createAccessDeniedException('Это не ваш товар.');
        }

        if ($item->getStatus() !== InventoryStatus::SELLING || $item->getBuyerArchetype() === null) {
            return $this->redirectToRoute('app_inventory');
        }

        return $this->render('inventory/sell.html.twig', [
            'item' => $item,
            'messages' => $item->getMessages(),
        ]);
    }

    #[Route('/api/inventory/{id}/start-sell', name: 'api_inventory_start_sell', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function startSell(
        InventoryItem $item,
        #[CurrentUser] User $user,
        MarketGeneratorService $marketGenerator,
    ): JsonResponse {
        if ($item->getUser()->getId() !== $user->getId()) {
            return $this->json(['ok' => false, 'error' => 'Доступ запрещён.'], Response::HTTP_FORBIDDEN);
        }

        if ($item->getStatus() === InventoryStatus::SOLD) {
            return $this->json(['ok' => false, 'error' => 'Этот товар уже продан.'], Response::HTTP_CONFLICT);
        }

        if ($item->getStatus() === InventoryStatus::IN_STOCK) {
            $marketGenerator->startSelling($item);
        }

        return $this->json([
            'ok' => true,
            'redirectUrl' => $this->generateUrl('app_inventory_sell', ['id' => $item->getId()]),
        ]);
    }

    #[Route('/api/inventory/{id}/message', name: 'api_inventory_message', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function sendSellMessage(
        InventoryItem $item,
        Request $request,
        #[CurrentUser] User $user,
        EntityManagerInterface $em,
        ModerationService $moderation,
        PromptBuilderService $promptBuilder,
        LlmClientService $llmClient,
    ): JsonResponse {
        if ($item->getUser()->getId() !== $user->getId()) {
            return $this->json(['ok' => false, 'error' => 'Доступ запрещён.'], Response::HTTP_FORBIDDEN);
        }

        if ($item->getStatus() !== InventoryStatus::SELLING || $item->getBuyerArchetype() === null) {
            return $this->json(['ok' => false, 'error' => 'Активного покупателя нет.'], Response::HTTP_CONFLICT);
        }

        $limiter = $this->chatMessageLimiter->create('chat_user_' . $user->getId());
        if (!$limiter->consume(1)->isAccepted()) {
            return $this->json([
                'ok' => false,
                'error' => 'Слишком много сообщений. Подождите немного (лимит 20 сообщ./мин).',
            ], Response::HTTP_TOO_MANY_REQUESTS);
        }

        $payload = json_decode($request->getContent(), true);
        $userText = trim((string) ($payload['message'] ?? ''));

        $modCheck = $moderation->checkUserMessage($userText);
        if (!$modCheck['allowed']) {
            if ($modCheck['reason'] === 'empty' || $modCheck['reason'] === 'too_long') {
                return $this->json(['ok' => false, 'error' => $modCheck['systemMessage']], Response::HTTP_BAD_REQUEST);
            }

            $em->persist(new ChatMessage(ChatMessage::SENDER_USER, $userText, inventoryItem: $item));

            $dealBroken = $modCheck['severe'];
            $newOffer = $item->getBuyerCurrentOfferFloat();

            if ($dealBroken) {
                $item->resetSellingSession();
            } else {
                // Штраф -15% к предложению покупателя за Prompt Injection
                $newOffer = max(1.0, round($newOffer * 0.85, 2));
                $item->setBuyerCurrentOffer($newOffer);
                $item->decrementSellMessagesLeft();
                if ($item->getSellMessagesLeft() <= 0) {
                    $item->resetSellingSession();
                    $dealBroken = true;
                }
            }

            $em->persist(new ChatMessage(
                ChatMessage::SENDER_SYSTEM,
                $modCheck['systemMessage'],
                inventoryItem: $item,
                priceAfter: $newOffer,
                mood: BotMood::ANGRY,
            ));
            $em->flush();

            return $this->json([
                'ok' => true,
                'sender' => ChatMessage::SENDER_SYSTEM,
                'reply' => $modCheck['systemMessage'],
                'mood' => BotMood::ANGRY->value,
                'moodLabel' => BotMood::ANGRY->label(),
                'currentPrice' => $newOffer,
                'messagesLeft' => $item->getSellMessagesLeft(),
                'status' => $item->getStatus()->value,
                'dealBroken' => $dealBroken,
            ]);
        }

        $llmMessages = $promptBuilder->buildSellMessages($item, $userText);

        $llmResult = $llmClient->negotiateSell(
            $llmMessages,
            $item->getBuyerCurrentOfferFloat(),
            $item->getBuyerMaxAcceptablePriceFloat(),
        );

        if (!$llmResult['ok']) {
            return $this->json([
                'ok' => false,
                'error' => $llmResult['reply_text'],
                'currentPrice' => $item->getBuyerCurrentOfferFloat(),
                'messagesLeft' => $item->getSellMessagesLeft(),
            ], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        $em->persist(new ChatMessage(ChatMessage::SENDER_USER, $userText, inventoryItem: $item));

        $item->setBuyerCurrentOffer($llmResult['new_price']);
        $item->decrementSellMessagesLeft();

        $dealBroken = $llmResult['deal_broken'] || $item->getSellMessagesLeft() <= 0;

        $em->persist(new ChatMessage(
            ChatMessage::SENDER_BOT,
            $llmResult['reply_text'],
            inventoryItem: $item,
            priceAfter: $item->getBuyerCurrentOfferFloat(),
            mood: $llmResult['mood'],
        ));

        $finalOffer = $item->getBuyerCurrentOfferFloat();
        $messagesLeft = $item->getSellMessagesLeft();

        if ($dealBroken) {
            $reasonText = $llmResult['deal_broken']
                ? 'Покупатель передумал и ушёл. Товар вернулся на склад.'
                : 'Закончились сообщения для торга. Товар вернулся на склад.';
            $em->persist(new ChatMessage(ChatMessage::SENDER_SYSTEM, $reasonText, inventoryItem: $item));
            $item->resetSellingSession();
        }

        $em->flush();

        return $this->json([
            'ok' => true,
            'sender' => ChatMessage::SENDER_BOT,
            'reply' => $llmResult['reply_text'],
            'mood' => $llmResult['mood']->value,
            'moodLabel' => $llmResult['mood']->label(),
            'currentPrice' => $finalOffer,
            'messagesLeft' => $messagesLeft,
            'status' => $item->getStatus()->value,
            'dealBroken' => $dealBroken,
        ]);
    }

    #[Route('/api/inventory/{id}/accept-sell', name: 'api_inventory_accept_sell', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function acceptSell(
        int $id,
        #[CurrentUser] User $user,
        EntityManagerInterface $em,
    ): JsonResponse {
        try {
            $result = $em->wrapInTransaction(function () use ($id, $user, $em): array {
                /** @var InventoryItem|null $item */
                $item = $em->find(InventoryItem::class, $id, LockMode::PESSIMISTIC_WRITE);

                if ($item === null) {
                    throw new \RuntimeException('Товар не найден.', Response::HTTP_NOT_FOUND);
                }

                if ($item->getUser()->getId() !== $user->getId()) {
                    throw new \RuntimeException('Доступ запрещён.', Response::HTTP_FORBIDDEN);
                }

                if ($item->getStatus() !== InventoryStatus::SELLING) {
                    throw new \RuntimeException('Товар не выставлен на продажу.', Response::HTTP_CONFLICT);
                }

                /** @var User $lockedUser */
                $lockedUser = $em->find(User::class, $user->getId(), LockMode::PESSIMISTIC_WRITE);
                $soldPrice = $item->getBuyerCurrentOfferFloat();

                $lockedUser->addBalance($soldPrice);
                $lockedUser->addXp(30);
                $lockedUser->incrementDealsCompleted();

                $item->setSoldPrice($soldPrice);
                $item->setSoldAt(new \DateTimeImmutable());
                $item->setStatus(InventoryStatus::SOLD);

                $em->flush();

                return [
                    'balance' => $lockedUser->getBalanceFloat(),
                    'xp' => $lockedUser->getXp(),
                    'level' => $lockedUser->getLevel(),
                    'soldPrice' => $soldPrice,
                ];
            });

            return $this->json(['ok' => true] + $result);
        } catch (\RuntimeException $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : Response::HTTP_BAD_REQUEST;

            return $this->json(['ok' => false, 'error' => $e->getMessage()], $code);
        }
    }

    #[Route('/api/inventory/{id}/reject-sell', name: 'api_inventory_reject_sell', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function rejectSell(
        int $id,
        #[CurrentUser] User $user,
        EntityManagerInterface $em,
    ): JsonResponse {
        try {
            $em->wrapInTransaction(function () use ($id, $user, $em): void {
                /** @var InventoryItem|null $item */
                $item = $em->find(InventoryItem::class, $id, LockMode::PESSIMISTIC_WRITE);

                if ($item === null) {
                    throw new \RuntimeException('Товар не найден.', Response::HTTP_NOT_FOUND);
                }

                if ($item->getUser()->getId() !== $user->getId()) {
                    throw new \RuntimeException('Доступ запрещён.', Response::HTTP_FORBIDDEN);
                }

                if ($item->getStatus() !== InventoryStatus::SELLING) {
                    throw new \RuntimeException('Товар не в активной продаже.', Response::HTTP_CONFLICT);
                }

                $item->resetSellingSession();
                $em->flush();
            });

            return $this->json(['ok' => true, 'status' => InventoryStatus::IN_STOCK->value]);
        } catch (\RuntimeException $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : Response::HTTP_BAD_REQUEST;

            return $this->json(['ok' => false, 'error' => $e->getMessage()], $code);
        }
    }
}