<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\UserRank;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity]
#[ORM\Table(name: 'users')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(type: Types::STRING, length: 64, unique: true)]
    private string $username = '';

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $roles = ['ROLE_USER'];

    #[ORM\Column(type: Types::STRING)]
    private string $password = '';

    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2)]
    private string $balance = '5000.00';

    #[ORM\Column(type: Types::INTEGER)]
    private int $xp = 0;

    #[ORM\Column(type: Types::INTEGER)]
    private int $level = 1;

    #[ORM\Column(type: Types::INTEGER)]
    private int $dealsCompleted = 0;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastMarketRefreshAt = null;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $avatarUrl = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2)]
    private string $totalRevenue = '0.00';

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2)]
    private string $bestDealProfit = '0.00';

    #[ORM\Column(type: Types::INTEGER)]
    private int $freeItemsClaimed = 0;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUsername(): string
    {
        return $this->username;
    }

    public function setUsername(string $username): static
    {
        $this->username = trim($username);

        return $this;
    }

    public function getUserIdentifier(): string
    {
        return $this->username;
    }

    /** @return list<string> */
    public function getRoles(): array
    {
        $roles = $this->roles;
        $roles[] = 'ROLE_USER';

        return array_values(array_unique($roles));
    }

    /** @param list<string> $roles */
    public function setRoles(array $roles): static
    {
        $this->roles = $roles;

        return $this;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;

        return $this;
    }

    public function eraseCredentials(): void
    {
    }

    public function getBalance(): string
    {
        return $this->balance;
    }

    public function getBalanceFloat(): float
    {
        return (float) $this->balance;
    }

    public function setBalance(string|float $balance): static
    {
        $this->balance = number_format((float) $balance, 2, '.', '');

        return $this;
    }

    public function addBalance(float $amount): static
    {
        $this->setBalance($this->getBalanceFloat() + $amount);

        return $this;
    }

    public function subtractBalance(float $amount): static
    {
        $this->setBalance($this->getBalanceFloat() - $amount);

        return $this;
    }

    public function getXp(): int
    {
        return $this->xp;
    }

    public function addXp(int $amount): static
    {
        $this->xp += max(0, $amount);
        // Прогрессивная формула: XP_need(N) = 80 * N * (N-1) / 2
        $this->recalculateLevel();

        return $this;
    }

    /**
     * XP, необходимое для достижения указанного уровня (накопленное).
     */
    public static function xpForLevel(int $level): int
    {
        if ($level <= 1) {
            return 0;
        }

        return 80 * $level * ($level - 1) / 2;
    }

    /**
     * Сколько XP нужно добрать до следующего уровня.
     */
    public function getXpForNextLevel(): int
    {
        $nextLevelXp = self::xpForLevel($this->level + 1);

        return max(0, $nextLevelXp - $this->xp);
    }

    /**
     * Сколько XP уже накоплено на текущем уровне (относительно начала уровня).
     */
    public function getXpProgressInLevel(): int
    {
        $currentLevelXp = self::xpForLevel($this->level);

        return $this->xp - $currentLevelXp;
    }

    /**
     * Сколько всего XP нужно для перехода с текущего уровня на следующий.
     */
    public function getXpNeededForLevelUp(): int
    {
        $nextLevelXp = self::xpForLevel($this->level + 1);
        $currentLevelXp = self::xpForLevel($this->level);

        return $nextLevelXp - $currentLevelXp;
    }

    /**
     * Прогресс на текущем уровне в процентах (0–100).
     */
    public function getXpProgressPercent(): int
    {
        $needed = $this->getXpNeededForLevelUp();

        return $needed > 0
            ? (int) round($this->getXpProgressInLevel() / $needed * 100)
            : 100;
    }

    private function recalculateLevel(): void
    {
        $level = 1;
        while (self::xpForLevel($level + 1) <= $this->xp) {
            $level++;
        }
        $this->level = min(50, max(1, $level));
    }

    public function getLevel(): int
    {
        return $this->level;
    }

    public function setLevel(int $level): static
    {
        $this->level = max(1, $level);

        return $this;
    }

    public function getRank(): UserRank
    {
        return UserRank::fromLevel($this->level);
    }

    public function getDealsCompleted(): int
    {
        return $this->dealsCompleted;
    }

    public function incrementDealsCompleted(): static
    {
        $this->dealsCompleted++;

        return $this;
    }

    public function getLastMarketRefreshAt(): ?\DateTimeImmutable
    {
        return $this->lastMarketRefreshAt;
    }

    public function setLastMarketRefreshAt(?\DateTimeImmutable $lastMarketRefreshAt): static
    {
        $this->lastMarketRefreshAt = $lastMarketRefreshAt;

        return $this;
    }

    public function getAvatarUrl(): ?string
    {
        return $this->avatarUrl;
    }

    public function setAvatarUrl(?string $avatarUrl): static
    {
        $this->avatarUrl = $avatarUrl;

        return $this;
    }

    public function getTotalRevenue(): string
    {
        return $this->totalRevenue;
    }

    public function getTotalRevenueFloat(): float
    {
        return (float) $this->totalRevenue;
    }

    public function addRevenue(float $amount): static
    {
        $this->totalRevenue = number_format($this->getTotalRevenueFloat() + $amount, 2, '.', '');

        return $this;
    }

    public function getBestDealProfit(): string
    {
        return $this->bestDealProfit;
    }

    public function getBestDealProfitFloat(): float
    {
        return (float) $this->bestDealProfit;
    }

    /**
     * Обновляет лучшую сделку, если переданная прибыль больше текущей.
     */
    public function updateBestDealProfit(float $profit): static
    {
        if ($profit > $this->getBestDealProfitFloat()) {
            $this->bestDealProfit = number_format($profit, 2, '.', '');
        }

        return $this;
    }

    public function getFreeItemsClaimed(): int
    {
        return $this->freeItemsClaimed;
    }

    public function incrementFreeItemsClaimed(): static
    {
        $this->freeItemsClaimed++;

        return $this;
    }
}