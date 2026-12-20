<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\BotMood;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'chat_messages')]
#[ORM\Index(name: 'idx_chat_market_lot', columns: ['market_lot_id', 'created_at'])]
#[ORM\Index(name: 'idx_chat_inventory_item', columns: ['inventory_item_id', 'created_at'])]
class ChatMessage
{
    public const SENDER_USER = 'user';
    public const SENDER_BOT = 'bot';
    public const SENDER_SYSTEM = 'system';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: MarketLot::class, inversedBy: 'messages')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?MarketLot $marketLot = null;

    #[ORM\ManyToOne(targetEntity: InventoryItem::class, inversedBy: 'messages')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?InventoryItem $inventoryItem = null;

    #[ORM\Column(type: Types::STRING, length: 16)]
    private string $sender;

    #[ORM\Column(type: Types::TEXT)]
    private string $content;

    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2, nullable: true)]
    private ?string $priceAfter = null;

    #[ORM\Column(type: Types::STRING, length: 16, nullable: true, enumType: BotMood::class)]
    private ?BotMood $mood = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        string $sender,
        string $content,
        ?MarketLot $marketLot = null,
        ?InventoryItem $inventoryItem = null,
        ?float $priceAfter = null,
        ?BotMood $mood = null
    ) {
        $this->sender = $sender;
        $this->content = $content;
        $this->marketLot = $marketLot;
        $this->inventoryItem = $inventoryItem;
        $this->priceAfter = $priceAfter === null ? null : number_format($priceAfter, 2, '.', '');
        $this->mood = $mood;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMarketLot(): ?MarketLot
    {
        return $this->marketLot;
    }

    public function getInventoryItem(): ?InventoryItem
    {
        return $this->inventoryItem;
    }

    public function getSender(): string
    {
        return $this->sender;
    }

    public function getContent(): string
    {
        return $this->content;
    }

    public function getPriceAfter(): ?string
    {
        return $this->priceAfter;
    }

    public function getMood(): ?BotMood
    {
        return $this->mood;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}