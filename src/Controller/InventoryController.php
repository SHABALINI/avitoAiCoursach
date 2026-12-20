<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\InventoryItem;
use App\Entity\User;
use App\Enum\InventoryStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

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
        $sort = $request->query->getString('sort', 'date');
        $dir = strtolower($request->query->getString('dir', 'desc'));

        if (!in_array($sort, ['date', 'price', 'profit'], true)) {
            $sort = 'date';
        }
        if (!in_array($dir, ['asc', 'desc'], true)) {
            $dir = 'desc';
        }

        $orderDir = strtoupper($dir);

        $qb = $em->createQueryBuilder()
            ->select('i', 't')
            ->from(InventoryItem::class, 'i')
            ->join('i.itemTemplate', 't')
            ->where('i.user = :user')
            ->andWhere('i.status = :status')
            ->setParameter('user', $user)
            ->setParameter('status', InventoryStatus::SOLD);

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

        $totalSpent = 0.0;
        $totalRevenue = 0.0;
        foreach ($items as $inv) {
            $totalSpent += $inv->getBoughtPriceFloat();
            $totalRevenue += (float) ($inv->getSoldPrice() ?? 0);
        }

        return $this->render('inventory/history.html.twig', [
            'items' => $items,
            'dealsCount' => count($items),
            'totalSpent' => $totalSpent,
            'totalRevenue' => $totalRevenue,
            'totalProfit' => $totalRevenue - $totalSpent,
            'currentSort' => $sort,
            'currentDir' => $dir,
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
}