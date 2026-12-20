<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'archetypes')]
class Archetype
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(type: Types::STRING, length: 120, unique: true)]
    private string $name = '';

    #[ORM\Column(type: Types::TEXT)]
    private string $systemPrompt = '';

    #[ORM\Column(type: Types::INTEGER)]
    private int $minDiscountPercent = 5;

    #[ORM\Column(type: Types::INTEGER)]
    private int $maxDiscountPercent = 20;

    #[ORM\Column(type: Types::INTEGER)]
    private int $maxOverpayPercent = 10;

    #[ORM\Column(type: Types::INTEGER)]
    private int $patienceLimit = 4;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getSystemPrompt(): string
    {
        return $this->systemPrompt;
    }

    public function setSystemPrompt(string $systemPrompt): static
    {
        $this->systemPrompt = $systemPrompt;

        return $this;
    }

    public function getMinDiscountPercent(): int
    {
        return $this->minDiscountPercent;
    }

    public function setMinDiscountPercent(int $minDiscountPercent): static
    {
        $this->minDiscountPercent = max(0, min(90, $minDiscountPercent));

        return $this;
    }

    public function getMaxDiscountPercent(): int
    {
        return $this->maxDiscountPercent;
    }

    public function setMaxDiscountPercent(int $maxDiscountPercent): static
    {
        $this->maxDiscountPercent = max($this->minDiscountPercent, min(90, $maxDiscountPercent));

        return $this;
    }

    public function getMaxOverpayPercent(): int
    {
        return $this->maxOverpayPercent;
    }

    public function setMaxOverpayPercent(int $maxOverpayPercent): static
    {
        $this->maxOverpayPercent = max(0, min(100, $maxOverpayPercent));

        return $this;
    }

    public function getPatienceLimit(): int
    {
        return $this->patienceLimit;
    }

    public function setPatienceLimit(int $patienceLimit): static
    {
        $this->patienceLimit = max(1, min(15, $patienceLimit));

        return $this;
    }
}