<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\MarketLot;
use App\Entity\User;
use App\Enum\ItemTier;
use App\Service\MarketGeneratorService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class MarketController extends AbstractController
{
    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function home(): Response
    {
        return $this->redirectToRoute('app_market');
    }

    #[Route('/market', name: 'app_market', methods: ['GET'])]
    public function market(
        #[CurrentUser] User $user,
        EntityManagerInterface $em,
        MarketGeneratorService $marketGenerator,
    ): Response {
        // Берём 9 последних созданных лотов пользователя (включая уже купленные/отменённые — они отображаются серыми)
        $lots = $em->getRepository(MarketLot::class)->findBy(
            ['user' => $user],
            ['createdAt' => 'DESC', 'id' => 'DESC'],
            9,
        );

        if ($lots === []) {
            $lots = $marketGenerator->generateMarket($user, ignoreCooldown: true);
        }

        // Сортируем по тиру: free -> cheap -> mid -> high -> luxury
        $tierOrder = [
            ItemTier::FREE->value => 0,
            ItemTier::CHEAP->value => 1,
            ItemTier::MID->value => 2,
            ItemTier::HIGH->value => 3,
            ItemTier::LUXURY->value => 4,
        ];

        usort($lots, static function (MarketLot $a, MarketLot $b) use ($tierOrder): int {
            $cmp = ($tierOrder[$a->getItemTemplate()->getTier()->value] ?? 99)
                <=> ($tierOrder[$b->getItemTemplate()->getTier()->value] ?? 99);

            return $cmp !== 0 ? $cmp : ($a->getId() <=> $b->getId());
        });

        return $this->render('market/index.html.twig', [
            'lots' => $lots,
            'cooldownRemaining' => $marketGenerator->getCooldownRemaining($user),
        ]);
    }

    #[Route('/lot/{id}', name: 'app_lot_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function showLot(
        MarketLot $lot,
        #[CurrentUser] User $user,
    ): Response {
        if ($lot->getUser()->getId() !== $user->getId()) {
            throw $this->createAccessDeniedException('Это не ваш лот.');
        }

        if ($lot->getItemTemplate()->getTier() === ItemTier::FREE) {
            return $this->redirectToRoute('app_market');
        }

        return $this->render('market/lot.html.twig', [
            'lot' => $lot,
            'messages' => $lot->getMessages(),
        ]);
    }
}