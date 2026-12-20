<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\LotStatus;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'market_lots')]
#[ORM\Index(name: 'idx_market_lot_user_status', columns: ['user_id', 'status'])]
class MarketLot
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne(targetEntity: ItemTemplate::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private ItemTemplate $itemTemplate;

    #[ORM\ManyToOne(targetEntity: Archetype::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Archetype $archetype;

    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2)]
    private string $initialPrice = '0.00';

    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2)]
    private string $currentPrice = '0.00';

    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2)]
    private string $minAcceptablePrice = '0.00';

    #[ORM\Column(type: Types::STRING, length: 16, enumType: LotStatus::class)]
    private LotStatus $status = LotStatus::ACTIVE;

    #[ORM\Column(type: Types::INTEGER)]
    private int $messagesLeft = 15;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    /** @var Collection<int, ChatMessage> */
    #[ORM\OneToMany(targetEntity: ChatMessage::class, mappedBy: 'marketLot', orphanRemoval: true)]
    #[ORM\OrderBy(['createdAt' => 'ASC', 'id' => 'ASC'])]
    private Collection $messages;

    #[ORM\Column(type: Types::STRING, length: 32, nullable: true)]
    private ?string $freeMiniGame = null;

    public function __construct(
        User $user,
        ItemTemplate $itemTemplate,
        Archetype $archetype,
        float $initialPrice,
        float $minAcceptablePrice
    ) {
        $this->user = $user;
        $this->itemTemplate = $itemTemplate;
        $this->archetype = $archetype;
        $this->setInitialPrice($initialPrice);
        $this->setCurrentPrice($initialPrice);
        $this->setMinAcceptablePrice($minAcceptablePrice);
        $this->createdAt = new \DateTimeImmutable();
        $this->messages = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getItemTemplate(): ItemTemplate
    {
        return $this->itemTemplate;
    }

    public function getArchetype(): Archetype
    {
        return $this->archetype;
    }

    public function getInitialPrice(): string
    {
        return $this->initialPrice;
    }

    public function getInitialPriceFloat(): float
    {
        return (float) $this->initialPrice;
    }

    public function setInitialPrice(string|float $initialPrice): static
    {
        $this->initialPrice = number_format((float) $initialPrice, 2, '.', '');

        return $this;
    }

    public function getCurrentPrice(): string
    {
        return $this->currentPrice;
    }

    public function getCurrentPriceFloat(): float
    {
        return (float) $this->currentPrice;
    }

    public function setCurrentPrice(string|float $currentPrice): static
    {
        $this->currentPrice = number_format(max(0.0, (float) $currentPrice), 2, '.', '');

        return $this;
    }

    public function getMinAcceptablePrice(): string
    {
        return $this->minAcceptablePrice;
    }

    public function getMinAcceptablePriceFloat(): float
    {
        return (float) $this->minAcceptablePrice;
    }

    public function setMinAcceptablePrice(string|float $minAcceptablePrice): static
    {
        $this->minAcceptablePrice = number_format(max(0.0, (float) $minAcceptablePrice), 2, '.', '');

        return $this;
    }

    public function getStatus(): LotStatus
    {
        return $this->status;
    }

    public function setStatus(LotStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->status === LotStatus::ACTIVE;
    }

    public function getMessagesLeft(): int
    {
        return $this->messagesLeft;
    }

    public function setMessagesLeft(int $messagesLeft): static
    {
        $this->messagesLeft = max(0, $messagesLeft);

        return $this;
    }

    public function decrementMessagesLeft(): static
    {
        if ($this->messagesLeft > 0) {
            $this->messagesLeft--;
        }

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /** @return Collection<int, ChatMessage> */
    public function getMessages(): Collection
    {
        return $this->messages;
    }

    public function getFreeMiniGame(): ?string
    {
        return $this->freeMiniGame;
    }

    public function setFreeMiniGame(?string $freeMiniGame): static
    {
        $this->freeMiniGame = $freeMiniGame;

        return $this;
    }
    
}