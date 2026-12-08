<?php

declare(strict_types=1);

namespace Beziworld\Infakt\Data;

use DateTimeInterface;
use InvalidArgumentException;

/**
 * Input of a corrective invoice (faktura korygująca).
 *
 * Every corrected line is given twice: as it was on the corrected invoice and as it should be.
 * The pairs are numbered as groups in the order they are given.
 */
final readonly class CorrectionRequest
{
    /**
     * @param list<array{0: Service, 1: Service}> $lines Pairs of [line before correction, line after correction].
     * @param string $reason "mistake" (calculation error or other obvious mistake) or "other" (e.g. return, discount).
     * @param array<string, mixed> $attributes Other corrective invoice fields, e.g. ['notes' => '...'].
     */
    public function __construct(
        public string $correctedInvoiceNumber,
        public array $lines,
        public string $reason = 'other',
        public ?string $correctedInvoiceUuid = null,
        public ?DateTimeInterface $correctedInvoiceDate = null,
        public ?int $clientId = null,
        public ?DateTimeInterface $invoiceDate = null,
        public ?DateTimeInterface $paymentDate = null,
        public array $attributes = [],
    ) {
        if (trim($correctedInvoiceNumber) === '') {
            throw new InvalidArgumentException('A correction needs the number of the corrected invoice.');
        }

        if ($lines === []) {
            throw new InvalidArgumentException('A correction needs at least one pair of lines.');
        }

        if (! in_array($reason, ['mistake', 'other'], true)) {
            throw new InvalidArgumentException(sprintf('Unsupported correction reason "%s", use "mistake" or "other".', $reason));
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $services = [];

        foreach ($this->lines as $index => [$before, $after]) {
            $services[] = ['group' => $index + 1, 'correction' => false] + $before->toArray();
            $services[] = ['group' => $index + 1, 'correction' => true] + $after->toArray();
        }

        $correction = [
            'corrected_invoice_number' => $this->correctedInvoiceNumber,
            'corrected_invoice_uuid' => $this->correctedInvoiceUuid,
            'corrected_invoice_date' => $this->correctedInvoiceDate?->format('Y-m-d'),
            'correction_reason' => $this->reason,
            'client_id' => $this->clientId,
            'invoice_date' => $this->invoiceDate?->format('Y-m-d'),
            'payment_date' => $this->paymentDate?->format('Y-m-d'),
            'services' => $services,
        ];

        return array_filter($correction, static fn(mixed $value): bool => $value !== null) + $this->attributes;
    }
}
