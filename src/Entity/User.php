<?php

declare(strict_types=1);

namespace App\Entity;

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
        // Простая формула прогрессии: каждые 100 XP — новый уровень
        $this->level = max(1, (int) floor($this->xp / 100) + 1);

        return $this;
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
}