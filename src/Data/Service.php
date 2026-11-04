<?php

declare(strict_types=1);

namespace Beziworld\Infakt\Data;

use InvalidArgumentException;

/**
 * Invoice line ("service" in inFakt).
 *
 * Amounts are integers in minor units (grosze). Give the net unit price or
 * the gross value; inFakt computes the remaining amounts.
 */
final readonly class Service
{
    /**
     * @param string $taxSymbol VAT rate symbol, e.g. "23", "8", "5", "0", "zw", "np".
     * @param array<string, mixed> $attributes Other fields, e.g. ['pkwiu' => '62.01.11.0', 'gtu_id' => 12, 'discount' => 10].
     */
    public function __construct(
        public string $name,
        public ?int $unitNetPrice = null,
        public ?int $grossPrice = null,
        public float $quantity = 1,
        public string $taxSymbol = '23',
        public string $unit = 'szt.',
        public array $attributes = [],
    ) {
        if ($unitNetPrice === null && $grossPrice === null) {
            throw new InvalidArgumentException('A service needs a unit net price or a gross price (in grosze).');
        }

        if ($quantity <= 0) {
            throw new InvalidArgumentException('Quantity must be positive.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'name' => $this->name,
            'tax_symbol' => $this->taxSymbol,
            'quantity' => $this->quantity,
            'unit' => $this->unit,
            'unit_net_price' => $this->unitNetPrice,
            'gross_price' => $this->grossPrice,
        ], static fn(mixed $value): bool => $value !== null) + $this->attributes;
    }
}
