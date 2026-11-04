<?php

declare(strict_types=1);

namespace Beziworld\Infakt\Data;

use Carbon\CarbonImmutable;

/**
 * Invoice returned by inFakt. Amounts are integers in minor units (grosze).
 */
final readonly class Invoice
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public string $uuid,
        public ?int $id,
        public ?string $number,
        public ?string $status,
        public int $netPrice,
        public int $taxPrice,
        public int $grossPrice,
        public int $leftToPay,
        public string $currency,
        public ?CarbonImmutable $invoiceDate,
        public ?CarbonImmutable $paymentDate,
        public ?string $clientCompanyName,
        public ?string $ksefNumber,
        public array $raw = [],
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $string = static fn(string $key): ?string => is_scalar($data[$key] ?? null) && (string) $data[$key] !== '' ? (string) $data[$key] : null;
        $int = static fn(string $key): int => is_numeric($data[$key] ?? null) ? (int) $data[$key] : 0;
        $date = static fn(string $key): ?CarbonImmutable => ($value = $string($key)) !== null ? CarbonImmutable::parse($value)->startOfDay() : null;

        return new self(
            uuid: $string('uuid') ?? '',
            id: is_numeric($data['id'] ?? null) ? (int) $data['id'] : null,
            number: $string('number'),
            status: $string('status'),
            netPrice: $int('net_price'),
            taxPrice: $int('tax_price'),
            grossPrice: $int('gross_price'),
            leftToPay: $int('left_to_pay'),
            currency: $string('currency') ?? 'PLN',
            invoiceDate: $date('invoice_date'),
            paymentDate: $date('payment_date'),
            clientCompanyName: $string('client_company_name'),
            ksefNumber: $string('ksef_number'),
            raw: $data,
        );
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }
}
