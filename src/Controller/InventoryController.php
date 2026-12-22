<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\InventoryItem;
use App\Entity\User;
use App\Enum\InventoryStatus;
use App\Service\MarketGeneratorService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use App\Entity\ChatMessage;
use App\Enum\BotMood;
use App\Service\LlmClientService;
use App\Service\ModerationService;
use App\Service\PromptBuilderService;

#[IsGranted('ROLE_USER')]
final class InventoryController extends AbstractController
{
    #[Route('/inventory', name: 'app_inventory', methods: ['GET'])]
    public function index(
        Request $request,
        EntityManagerInterface $em,
        #[CurrentUser] User $user,
    ): Response {
        $sort = $request->query->getString('sort', 'date');
        $dir = strtolower($request->query->getString('dir', 'desc'));

        if (!in_array($sort, ['date', 'price'], true)) {
            $sort = 'date';
        }
        if (!in_array($dir, ['asc', 'desc'], true)) {
            $dir = 'desc';
        }

        $orderField = match ($sort) {
            'price' => 'i.boughtPrice',
            default => 'i.boughtAt',
        };
        $orderDir = strtoupper($dir);

        $items = $em->createQueryBuilder()
            ->select('i', 't')
            ->from(InventoryItem::class, 'i')
            ->join('i.itemTemplate', 't')
            ->where('i.user = :user')
            ->andWhere('i.status IN (:statuses)')
            ->setParameter('user', $user)
            ->setParameter('statuses', [InventoryStatus::IN_STOCK, InventoryStatus::SELLING])
            ->orderBy($orderField, $orderDir)
            ->addOrderBy('i.id', $orderDir)
            ->getQuery()
            ->getResult();

        return $this->render('inventory/index.html.twig', [
            'items' => $items,
            'currentSort' => $sort,
            'currentDir' => $dir,
        ]);
    }

    #[Route('/history', name: 'app_history', methods: ['GET'])]
    public function history(
        Request $request,
        EntityManagerInterface $em,
        #[CurrentUser] User $user,
    ): Response {
        $perPage = 21;
        $sort = $request->query->getString('sort', 'date');
        $dir = strtolower($request->query->getString('dir', 'desc'));
        $page = max(1, $request->query->getInt('page', 1));

        if (!in_array($sort, ['date', 'price', 'profit'], true)) {
            $sort = 'date';
        }
        if (!in_array($dir, ['asc', 'desc'], true)) {
            $dir = 'desc';
        }

        // 1. Общая статистика по всем проданным товарам
        $summary = $em->createQueryBuilder()
            ->select(
                'COUNT(i.id) AS dealsCount',
                'COALESCE(SUM(i.boughtPrice), 0) AS totalSpent',
                'COALESCE(SUM(i.soldPrice), 0) AS totalRevenue',
            )
            ->from(InventoryItem::class, 'i')
            ->where('i.user = :user')
            ->andWhere('i.status = :status')
            ->setParameter('user', $user)
            ->setParameter('status', InventoryStatus::SOLD)
            ->getQuery()
            ->getSingleResult();

        $dealsCount = (int) $summary['dealsCount'];
        $totalSpent = (float) $summary['totalSpent'];
        $totalRevenue = (float) $summary['totalRevenue'];
        $totalPages = max(1, (int) ceil($dealsCount / $perPage));
        $page = min($page, $totalPages);

        // 2. Только 20 товаров для текущей страницы
        $orderDir = strtoupper($dir);
        $qb = $em->createQueryBuilder()
            ->select('i', 't')
            ->from(InventoryItem::class, 'i')
            ->join('i.itemTemplate', 't')
            ->where('i.user = :user')
            ->andWhere('i.status = :status')
            ->setParameter('user', $user)
            ->setParameter('status', InventoryStatus::SOLD)
            ->setFirstResult(($page - 1) * $perPage)
            ->setMaxResults($perPage);

        if ($sort === 'price') {
            $qb->orderBy('i.soldPrice', $orderDir)->addOrderBy('i.id', $orderDir);
        } elseif ($sort === 'profit') {
            $qb->addSelect('(i.soldPrice - i.boughtPrice) AS HIDDEN netProfit')
                ->orderBy('netProfit', $orderDir)
                ->addOrderBy('i.id', $orderDir);
        } else {
            $qb->orderBy('i.id', $orderDir);
        }

        /** @var list<InventoryItem> $items */
        $items = $qb->getQuery()->getResult();

        return $this->render('inventory/history.html.twig', [
            'items' => $items,
            'dealsCount' => $dealsCount,
            'totalSpent' => $totalSpent,
            'totalRevenue' => $totalRevenue,
            'totalProfit' => $totalRevenue - $totalSpent,
            'currentSort' => $sort,
            'currentDir' => $dir,
            'currentPage' => $page,
            'totalPages' => $totalPages,
        ]);
    }

    #[Route('/inventory/{id}/sell', name: 'app_inventory_sell', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function sell(
        InventoryItem $item,
        #[CurrentUser] User $user,
    ): Response {
        if ($item->getUser()->getId() !== $user->getId()) {
            throw $this->createAccessDeniedException('Это не ваш товар.');
        }

        if ($item->getStatus() !== InventoryStatus::SELLING) {
            $this->addFlash('error', 'Сначала найдите покупателя для этого товара.');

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
        MarketGeneratorService $marketGenerator,
        #[CurrentUser] User $user,
    ): JsonResponse {
        if ($item->getUser()->getId() !== $user->getId()) {
            return $this->json(['ok' => false, 'error' => 'Это не ваш товар.'], Response::HTTP_FORBIDDEN);
        }

        if ($item->getStatus() !== InventoryStatus::IN_STOCK) {
            return $this->json(['ok' => false, 'error' => 'Товар уже в продаже или продан.'], Response::HTTP_CONFLICT);
        }

        // TODO: проверьте название метода в MarketGeneratorService
        $marketGenerator->startSelling($item);

        return $this->json([
            'ok' => true,
            'redirectUrl' => $this->generateUrl('app_inventory_sell', ['id' => $item->getId()]),
        ]);
    }

    #[Route('/api/inventory/{id}/accept-sell', name: 'api_inventory_accept_sell', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function acceptSell(
        InventoryItem $item,
        EntityManagerInterface $em,
        #[CurrentUser] User $user,
    ): JsonResponse {
        if ($item->getUser()->getId() !== $user->getId()) {
            return $this->json(['ok' => false, 'error' => 'Это не ваш товар.'], Response::HTTP_FORBIDDEN);
        }

        if ($item->getStatus() !== InventoryStatus::SELLING) {
            return $this->json(['ok' => false, 'error' => 'Этот товар сейчас не на продаже.'], Response::HTTP_CONFLICT);
        }

        $finalPrice = (float) ($item->getBuyerCurrentOffer() ?? 0);
        if ($finalPrice <= 0.0) {
            return $this->json(['ok' => false, 'error' => 'Некорректная цена сделки.'], Response::HTTP_BAD_REQUEST);
        }

        $em->wrapInTransaction(function () use ($em, $item, $user, $finalPrice): void {
            $item->setSoldPrice($finalPrice);
            $item->setStatus(InventoryStatus::SOLD);

            if (method_exists($item, 'setSoldAt')) {
                $item->setSoldAt(new \DateTimeImmutable());
            }

            $user->setBalance((float) $user->getBalance() + $finalPrice);

            // Обновляем статистику
            $boughtPrice = $item->getBoughtPriceFloat();
            $profit = $finalPrice - $boughtPrice;
            $user->addRevenue($finalPrice);
            $user->updateBestDealProfit($profit);

            // Опыт за успешную продажу
            $user->addXp(10);

            $em->flush();
        });

        return $this->json([
            'ok' => true,
            'balance' => (float) $user->getBalance(),
        ]);
    }

    #[Route('/api/inventory/{id}/reject-sell', name: 'api_inventory_reject_sell', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function rejectSell(
        InventoryItem $item,
        EntityManagerInterface $em,
        #[CurrentUser] User $user,
    ): JsonResponse {
        if ($item->getUser()->getId() !== $user->getId()) {
            return $this->json(['ok' => false, 'error' => 'Это не ваш товар.'], Response::HTTP_FORBIDDEN);
        }

        if ($item->getStatus() !== InventoryStatus::SELLING) {
            return $this->json(['ok' => false, 'error' => 'Этот товар сейчас не на продаже.'], Response::HTTP_CONFLICT);
        }

        $item->setStatus(InventoryStatus::IN_STOCK);
        $em->flush();

        return $this->json([
            'ok' => true,
            'redirectUrl' => $this->generateUrl('app_inventory'),
        ]);
    }

    #[Route('/api/inventory/{id}/message', name: 'api_inventory_message', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function sendSellMessage(
        InventoryItem $item,
        Request $request,
        EntityManagerInterface $em,
        ModerationService $moderationService,
        PromptBuilderService $promptBuilder,
        LlmClientService $llmClient,
        #[CurrentUser] User $user,
    ): JsonResponse {
        if ($item->getUser()->getId() !== $user->getId()) {
            return $this->json(['ok' => false, 'error' => 'Это не ваш товар.'], Response::HTTP_FORBIDDEN);
        }

        if ($item->getStatus() !== InventoryStatus::SELLING) {
            return $this->json(['ok' => false, 'error' => 'Этот товар сейчас не на продаже.'], Response::HTTP_CONFLICT);
        }

        if ($item->getSellMessagesLeft() <= 0) {
            return $this->json([
                'ok' => false,
                'error' => 'Лимит сообщений исчерпан.',
                'dealBroken' => true,
            ], Response::HTTP_CONFLICT);
        }

        $data = json_decode($request->getContent(), true);
        $text = trim((string) ($data['message'] ?? $data['text'] ?? ''));

        $check = $moderationService->checkUserMessage($text);
        if (!$check['allowed']) {
            if ($check['reason'] === 'empty' || $check['reason'] === 'too_long') {
                return $this->json(['ok' => false, 'error' => $check['systemMessage']], Response::HTTP_BAD_REQUEST);
            }

            $userMsg = new ChatMessage(ChatMessage::SENDER_USER, $text, inventoryItem: $item);
            $sysMsg = new ChatMessage(ChatMessage::SENDER_SYSTEM, $check['systemMessage'], inventoryItem: $item);
            $em->persist($userMsg);
            $em->persist($sysMsg);

            $dealBroken = false;
            $newOffer = $item->getBuyerCurrentOfferFloat();

            if ($check['severe']) {
                $item->setStatus(InventoryStatus::IN_STOCK);
                $dealBroken = true;
            } elseif ($check['reason'] === 'prompt_injection') {
                $newOffer = max(1.0, round($newOffer * 0.85, 2));
                $item->setBuyerCurrentOffer($newOffer);
                $item->setSellMessagesLeft(max(0, $item->getSellMessagesLeft() - 1));
                if ($item->getSellMessagesLeft() === 0) {
                    $item->setStatus(InventoryStatus::IN_STOCK);
                    $dealBroken = true;
                }
            }

            $em->flush();

            return $this->json([
                'ok' => true,
                'sender' => 'system',
                'reply' => $check['systemMessage'],
                'currentPrice' => $newOffer,
                'messagesLeft' => $item->getSellMessagesLeft(),
                'mood' => BotMood::ANGRY->value,
                'moodLabel' => 'Злой',
                'dealBroken' => $dealBroken,
            ]);
        }

        // Важно: строим промпт ДО сохранения текущего сообщения в коллекцию,
        // иначе оно попадёт в историю дважды
        $promptMessages = $promptBuilder->buildSellMessages($item, $text);

        $result = $llmClient->negotiateSell(
            $promptMessages,
            $item->getBuyerCurrentOfferFloat(),
            $item->getBuyerMaxAcceptablePriceFloat(),
        );

        $userMsg = new ChatMessage(
            ChatMessage::SENDER_USER,
            $text,
            inventoryItem: $item,
        );
        $botMsg = new ChatMessage(
            ChatMessage::SENDER_BOT,
            $result['reply_text'],
            inventoryItem: $item,
            priceAfter: $result['new_price'],
            mood: $result['mood'],
        );

        $em->persist($userMsg);
        $em->persist($botMsg);

        $item->setBuyerCurrentOffer($result['new_price']);
        $messagesLeft = max(0, $item->getSellMessagesLeft() - 1);
        $item->setSellMessagesLeft($messagesLeft);

        $dealBroken = $result['deal_broken'] || $messagesLeft === 0;
        if ($dealBroken) {
            $item->setStatus(InventoryStatus::IN_STOCK);
        }

        $em->flush();

        $moodLabel = match ($result['mood']) {
            BotMood::FRIENDLY => 'Дружелюбен',
            BotMood::NEUTRAL => 'Нейтрален',
            BotMood::ANNOYED => 'Раздражён',
            BotMood::ANGRY => 'Злой',
        };

        return $this->json([
            'ok' => $result['ok'],
            'reply' => $result['reply_text'],
            'replyText' => $result['reply_text'],
            'newPrice' => $result['new_price'],
            'currentPrice' => $result['new_price'],
            'messagesLeft' => $messagesLeft,
            'mood' => $result['mood']->value,
            'moodLabel' => $moodLabel,
            'dealBroken' => $dealBroken,
        ]);
    }
}