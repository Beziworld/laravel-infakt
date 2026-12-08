<?php

declare(strict_types=1);

namespace Beziworld\Infakt\Data;

/**
 * State of the KSeF submission of an invoice.
 *
 * Statuses: "pending" (queued), "sent" (awaiting KSeF), "success" (accepted, the KSeF number is set),
 * "error" (rejected, see $description), "cancelled", and "rejected" (not sent at all, bulk submissions only).
 */
final readonly class KsefStatus
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public string $status,
        public ?string $invoiceUuid = null,
        public ?string $ksefNumber = null,
        public ?string $description = null,
        public ?string $requestUuid = null,
        public ?string $invoiceKind = null,
        public array $raw = [],
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $string = static fn(string $key): ?string => is_scalar($data[$key] ?? null) && (string) $data[$key] !== '' ? (string) $data[$key] : null;

        return new self(
            status: $string('status') ?? 'pending',
            invoiceUuid: $string('invoice_uuid'),
            ksefNumber: $string('ksef_number'),
            description: $string('status_description'),
            requestUuid: $string('request_uuid'),
            invoiceKind: $string('invoice_kind'),
            raw: $data,
        );
    }

    /**
     * KSeF accepted the invoice and assigned its number.
     */
    public function isAccepted(): bool
    {
        return $this->status === 'success';
    }

    /**
     * The submission is still waiting to be sent or for the KSeF response.
     */
    public function isPending(): bool
    {
        return $this->status === 'pending' || $this->status === 'sent';
    }

    /**
     * The submission ended without a KSeF number.
     */
    public function isFailed(): bool
    {
        return in_array($this->status, ['error', 'cancelled', 'rejected'], true);
    }
}
