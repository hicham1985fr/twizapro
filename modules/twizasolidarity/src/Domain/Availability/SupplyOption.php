<?php
/**
 * TWIZA Solidarity — one way a product might be supplied.
 *
 * Carries the offer it came from, the cooperative behind it, the kind of
 * supply it represents and how long preparation would take. It carries no
 * quantity beyond what is genuinely in stock, because a production capacity is
 * not stock and must never be totalled as if it were (ADR-091).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Availability;

final class SupplyOption
{
    /** @var int */
    private $idOffer;

    /** @var string */
    private $offerCode;

    /** @var int */
    private $idCooperative;

    /** @var string */
    private $cooperativeName;

    /** @var string one of SupplyOptionType */
    private $type;

    /** @var string the offer's supply mode, as declared */
    private $supplyMode;

    /** @var int sellable stock under this offer — 0 for a pure future supply */
    private $sellableQuantity;

    /** @var PreparationEstimate */
    private $preparation;

    public function __construct(
        int $idOffer,
        string $offerCode,
        int $idCooperative,
        string $cooperativeName,
        string $type,
        string $supplyMode,
        int $sellableQuantity,
        PreparationEstimate $preparation
    ) {
        $this->idOffer = $idOffer;
        $this->offerCode = $offerCode;
        $this->idCooperative = $idCooperative;
        $this->cooperativeName = $cooperativeName;
        $this->type = $type;
        $this->supplyMode = $supplyMode;
        $this->sellableQuantity = max(0, $sellableQuantity);
        $this->preparation = $preparation;
    }

    public function idOffer(): int
    {
        return $this->idOffer;
    }

    public function offerCode(): string
    {
        return $this->offerCode;
    }

    public function idCooperative(): int
    {
        return $this->idCooperative;
    }

    public function type(): string
    {
        return $this->type;
    }

    public function supplyMode(): string
    {
        return $this->supplyMode;
    }

    public function sellableQuantity(): int
    {
        return $this->sellableQuantity;
    }

    public function preparation(): PreparationEstimate
    {
        return $this->preparation;
    }

    public function isMadeToOrder(): bool
    {
        return $this->type === SupplyOptionType::MADE_TO_ORDER;
    }

    public function isPresentStock(): bool
    {
        return SupplyOptionType::isPresentStock($this->type);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id_offer' => $this->idOffer,
            'offer_code' => $this->offerCode,
            'id_cooperative' => $this->idCooperative,
            'cooperative_name' => $this->cooperativeName,
            'type' => $this->type,
            'supply_mode' => $this->supplyMode,
            'sellable_quantity' => $this->sellableQuantity,
            'preparation' => $this->preparation->toArray(),
        ];
    }
}
