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
     * @param string|null $kind "vat", "proforma", "correction", ...
     * @param int $paidPrice Amount already paid, in grosze.
     * @param KsefStatus|null $ksef KSeF submission state, null when the invoice was never submitted.
     * @param int|null $parentId Id of the corrected invoice, for corrective invoices.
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
        public ?string $kind = null,
        public int $paidPrice = 0,
        public ?CarbonImmutable $paidDate = null,
        public ?KsefStatus $ksef = null,
        public ?int $parentId = null,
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
            ksefNumber: $string('ksef_number') ?? (is_array($data['ksef_data'] ?? null) && is_string($data['ksef_data']['ksef_number'] ?? null) ? $data['ksef_data']['ksef_number'] : null),
            raw: $data,
            kind: $string('kind'),
            paidPrice: $int('paid_price'),
            paidDate: $date('paid_date'),
            ksef: is_array($data['ksef_data'] ?? null) ? KsefStatus::fromArray($data['ksef_data']) : null,
            parentId: is_numeric($data['parent_id'] ?? null) ? (int) $data['parent_id'] : null,
        );
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }

    public function isProforma(): bool
    {
        return $this->kind === 'proforma';
    }

    public function isCorrection(): bool
    {
        return $this->kind === 'correction';
    }

    /**
     * KSeF accepted the invoice and assigned its number.
     */
    public function isInKsef(): bool
    {
        return $this->ksefNumber !== null && ($this->ksef === null || $this->ksef->isAccepted());
    }
}
