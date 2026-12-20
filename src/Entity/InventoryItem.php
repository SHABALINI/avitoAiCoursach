<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\InventoryStatus;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'inventory_items')]
#[ORM\Index(name: 'idx_inventory_user_status', columns: ['user_id', 'status'])]
class InventoryItem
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

    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2)]
    private string $boughtPrice = '0.00';

    #[ORM\Column(type: Types::STRING, length: 16, enumType: InventoryStatus::class)]
    private InventoryStatus $status = InventoryStatus::IN_STOCK;

    #[ORM\ManyToOne(targetEntity: Archetype::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Archetype $buyerArchetype = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2, nullable: true)]
    private ?string $buyerInitialOffer = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2, nullable: true)]
    private ?string $buyerCurrentOffer = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2, nullable: true)]
    private ?string $buyerMaxAcceptablePrice = null;

    #[ORM\Column(type: Types::INTEGER)]
    private int $sellMessagesLeft = 15;

    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2, nullable: true)]
    private ?string $soldPrice = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $boughtAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $soldAt = null;

    /** @var Collection<int, ChatMessage> */
    #[ORM\OneToMany(targetEntity: ChatMessage::class, mappedBy: 'inventoryItem', orphanRemoval: true)]
    #[ORM\OrderBy(['createdAt' => 'ASC', 'id' => 'ASC'])]
    private Collection $messages;

    public function __construct(User $user, ItemTemplate $itemTemplate, float $boughtPrice)
    {
        $this->user = $user;
        $this->itemTemplate = $itemTemplate;
        $this->setBoughtPrice($boughtPrice);
        $this->boughtAt = new \DateTimeImmutable();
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

    public function getBoughtPrice(): string
    {
        return $this->boughtPrice;
    }

    public function getBoughtPriceFloat(): float
    {
        return (float) $this->boughtPrice;
    }

    public function setBoughtPrice(string|float $boughtPrice): static
    {
        $this->boughtPrice = number_format(max(0.0, (float) $boughtPrice), 2, '.', '');

        return $this;
    }

    public function getStatus(): InventoryStatus
    {
        return $this->status;
    }

    public function setStatus(InventoryStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getBuyerArchetype(): ?Archetype
    {
        return $this->buyerArchetype;
    }

    public function setBuyerArchetype(?Archetype $buyerArchetype): static
    {
        $this->buyerArchetype = $buyerArchetype;

        return $this;
    }

    public function getBuyerInitialOffer(): ?string
    {
        return $this->buyerInitialOffer;
    }

    public function getBuyerInitialOfferFloat(): float
    {
        return (float) ($this->buyerInitialOffer ?? 0.0);
    }

    public function setBuyerInitialOffer(string|float|null $buyerInitialOffer): static
    {
        $this->buyerInitialOffer = $buyerInitialOffer === null
            ? null
            : number_format(max(0.0, (float) $buyerInitialOffer), 2, '.', '');

        return $this;
    }

    public function getBuyerCurrentOffer(): ?string
    {
        return $this->buyerCurrentOffer;
    }

    public function getBuyerCurrentOfferFloat(): float
    {
        return (float) ($this->buyerCurrentOffer ?? 0.0);
    }

    public function setBuyerCurrentOffer(string|float|null $buyerCurrentOffer): static
    {
        $this->buyerCurrentOffer = $buyerCurrentOffer === null
            ? null
            : number_format(max(0.0, (float) $buyerCurrentOffer), 2, '.', '');

        return $this;
    }

    public function getBuyerMaxAcceptablePrice(): ?string
    {
        return $this->buyerMaxAcceptablePrice;
    }

    public function getBuyerMaxAcceptablePriceFloat(): float
    {
        return (float) ($this->buyerMaxAcceptablePrice ?? 0.0);
    }

    public function setBuyerMaxAcceptablePrice(string|float|null $buyerMaxAcceptablePrice): static
    {
        $this->buyerMaxAcceptablePrice = $buyerMaxAcceptablePrice === null
            ? null
            : number_format(max(0.0, (float) $buyerMaxAcceptablePrice), 2, '.', '');

        return $this;
    }

    public function getSellMessagesLeft(): int
    {
        return $this->sellMessagesLeft;
    }

    public function setSellMessagesLeft(int $sellMessagesLeft): static
    {
        $this->sellMessagesLeft = max(0, $sellMessagesLeft);

        return $this;
    }

    public function decrementSellMessagesLeft(): static
    {
        if ($this->sellMessagesLeft > 0) {
            $this->sellMessagesLeft--;
        }

        return $this;
    }

    public function getSoldPrice(): ?string
    {
        return $this->soldPrice;
    }

    public function setSoldPrice(string|float|null $soldPrice): static
    {
        $this->soldPrice = $soldPrice === null
            ? null
            : number_format(max(0.0, (float) $soldPrice), 2, '.', '');

        return $this;
    }

    public function getBoughtAt(): \DateTimeImmutable
    {
        return $this->boughtAt;
    }

    public function getSoldAt(): ?\DateTimeImmutable
    {
        return $this->soldAt;
    }

    public function setSoldAt(?\DateTimeImmutable $soldAt): static
    {
        $this->soldAt = $soldAt;

        return $this;
    }

    public function resetSellingSession(): static
    {
        $this->status = InventoryStatus::IN_STOCK;
        $this->buyerArchetype = null;
        $this->buyerInitialOffer = null;
        $this->buyerCurrentOffer = null;
        $this->buyerMaxAcceptablePrice = null;
        $this->sellMessagesLeft = 15;

        return $this;
    }

    /** @return Collection<int, ChatMessage> */
    public function getMessages(): Collection
    {
        return $this->messages;
    }
}