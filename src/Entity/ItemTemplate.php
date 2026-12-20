<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ItemTier;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'item_templates')]
class ItemTemplate
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(type: Types::STRING, length: 180)]
    private string $title = '';

    #[ORM\Column(type: Types::TEXT)]
    private string $description = '';

    #[ORM\Column(name: 'item_condition', type: Types::STRING, length: 64)]
    private string $condition = 'Б/у';

    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2)]
    private string $baseMarketPrice = '0.00';

    #[ORM\Column(type: Types::STRING, length: 16, enumType: ItemTier::class)]
    private ItemTier $tier = ItemTier::CHEAP;

    #[ORM\Column(type: Types::TEXT)]
    private string $itemPrompt = '';

    #[ORM\Column(type: Types::STRING, length: 255)]
    private string $imageUrl = '/images/items/default.svg';

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function setDescription(string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getCondition(): string
    {
        return $this->condition;
    }

    public function setCondition(string $condition): static
    {
        $this->condition = $condition;

        return $this;
    }

    public function getBaseMarketPrice(): string
    {
        return $this->baseMarketPrice;
    }

    public function getBaseMarketPriceFloat(): float
    {
        return (float) $this->baseMarketPrice;
    }

    public function setBaseMarketPrice(string|float $baseMarketPrice): static
    {
        $this->baseMarketPrice = number_format((float) $baseMarketPrice, 2, '.', '');

        return $this;
    }

    public function getTier(): ItemTier
    {
        return $this->tier;
    }

    public function setTier(ItemTier $tier): static
    {
        $this->tier = $tier;

        return $this;
    }

    public function getItemPrompt(): string
    {
        return $this->itemPrompt;
    }

    public function setItemPrompt(string $itemPrompt): static
    {
        $this->itemPrompt = $itemPrompt;

        return $this;
    }

    public function getImageUrl(): string
    {
        return $this->imageUrl;
    }

    public function setImageUrl(string $imageUrl): static
    {
        $this->imageUrl = $imageUrl;

        return $this;
    }
}