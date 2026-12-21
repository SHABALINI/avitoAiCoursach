<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\InventoryItem;
use App\Entity\User;
use App\Enum\InventoryStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class ProfileController extends AbstractController
{
    private const int AVATAR_MAX_SIZE = 2 * 1024 * 1024; // 2 MB
    private const int AVATAR_SIZE = 256; // px

    #[Route('/profile', name: 'app_profile', methods: ['GET'])]
    public function index(
        EntityManagerInterface $em,
        #[CurrentUser] User $user,
    ): Response {
        // Единственный агрегатный запрос — вся статистика разом
        $stats = $em->createQueryBuilder()
            ->select(
                'COUNT(i.id) AS totalItems',
                'COALESCE(SUM(CASE WHEN i.status = :sold THEN 1 ELSE 0 END), 0) AS totalSold',
                'COALESCE(SUM(CASE WHEN i.status = :inStock OR i.status = :selling THEN 1 ELSE 0 END), 0) AS totalInStock',
                'COALESCE(SUM(i.boughtPrice), 0) AS totalSpent',
                'COALESCE(SUM(i.soldPrice), 0) AS totalEarned',
                'COALESCE(MAX(i.soldPrice - i.boughtPrice), 0) AS bestDealProfit',
            )
            ->from(InventoryItem::class, 'i')
            ->where('i.user = :user')
            ->setParameter('user', $user)
            ->setParameter('sold', InventoryStatus::SOLD)
            ->setParameter('inStock', InventoryStatus::IN_STOCK)
            ->setParameter('selling', InventoryStatus::SELLING)
            ->getQuery()
            ->getSingleResult();

        $totalItems = (int) $stats['totalItems'];
        $totalSold = (int) $stats['totalSold'];
        $totalInStock = (int) $stats['totalInStock'];
        $totalSpent = (float) $stats['totalSpent'];
        $totalEarned = (float) $stats['totalEarned'];
        $bestDealProfit = (float) $stats['bestDealProfit'];
        $totalProfit = $totalEarned - $totalSpent;

        $rank = $user->getRank();

        return $this->render('profile/index.html.twig', [
            'rank' => $rank,
            'xpProgress' => $user->getXpProgressInLevel(),
            'xpNeeded' => $user->getXpNeededForLevelUp(),
            'xpPercent' => $user->getXpProgressPercent(),
            'totalItems' => $totalItems,
            'totalSold' => $totalSold,
            'totalInStock' => $totalInStock,
            'totalSpent' => $totalSpent,
            'totalEarned' => $totalEarned,
            'totalProfit' => $totalProfit,
            'bestDealProfit' => $bestDealProfit,
        ]);
    }

    #[Route('/profile/avatar', name: 'app_profile_avatar', methods: ['POST'])]
    public function uploadAvatar(
        Request $request,
        EntityManagerInterface $em,
        #[CurrentUser] User $user,
    ): Response {
        if (!$this->isCsrfTokenValid('avatar', (string) $request->request->get('_csrf_token'))) {
            $this->addFlash('error', 'Неверный CSRF-токен.');

            return $this->redirectToRoute('app_profile');
        }

        /** @var UploadedFile|null $file */
        $file = $request->files->get('avatar');

        if ($file === null || !$file->isValid()) {
            $this->addFlash('error', 'Файл не загружен или повреждён.');

            return $this->redirectToRoute('app_profile');
        }

        // Проверка типа
        $allowedMime = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        if (!in_array($file->getMimeType(), $allowedMime, true)) {
            $this->addFlash('error', 'Допустимые форматы: JPG, PNG, GIF, WebP.');

            return $this->redirectToRoute('app_profile');
        }

        // Проверка размера
        if ($file->getSize() > self::AVATAR_MAX_SIZE) {
            $this->addFlash('error', 'Файл слишком большой. Максимум 2 МБ.');

            return $this->redirectToRoute('app_profile');
        }

        // Сжатие и ресайз через GD
        $image = match ($file->getMimeType()) {
            'image/jpeg' => @imagecreatefromjpeg($file->getPathname()),
            'image/png' => @imagecreatefrompng($file->getPathname()),
            'image/gif' => @imagecreatefromgif($file->getPathname()),
            'image/webp' => @imagecreatefromwebp($file->getPathname()),
            default => false,
        };

        if ($image === false) {
            $this->addFlash('error', 'Не удалось обработать изображение.');

            return $this->redirectToRoute('app_profile');
        }

        $origW = imagesx($image);
        $origH = imagesy($image);
        $size = min(self::AVATAR_SIZE, $origW, $origH);

        // Квадратный кроп из центра
        $srcX = (int) (($origW - $size) / 2);
        $srcY = (int) (($origH - $size) / 2);

        $thumb = imagecreatetruecolor(self::AVATAR_SIZE, self::AVATAR_SIZE);
        imagefill($thumb, 0, 0, imagecolorallocate($thumb, 240, 240, 240));
        imagecopyresampled($thumb, $image, 0, 0, max(0, $srcX), max(0, $srcY), self::AVATAR_SIZE, self::AVATAR_SIZE, $size, $size);
        imagedestroy($image);

        // Сохраняем в WebP с качеством 80%
        $uploadDir = $this->getParameter('kernel.project_dir') . '/public/uploads/avatars';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $filename = sprintf('u%d_%d.webp', $user->getId(), time());
        $destPath = $uploadDir . '/' . $filename;
        imagewebp($thumb, $destPath, 80);
        imagedestroy($thumb);

        // Удаляем старую аватарку, если была
        $oldAvatar = $user->getAvatarUrl();
        if ($oldAvatar !== null) {
            $oldPath = $uploadDir . '/' . basename($oldAvatar);
            if (is_file($oldPath)) {
                @unlink($oldPath);
            }
        }

        $user->setAvatarUrl('/uploads/avatars/' . $filename);
        $em->flush();

        $this->addFlash('success', 'Аватарка обновлена!');

        return $this->redirectToRoute('app_profile');
    }
}
