<?php

declare(strict_types=1);

namespace Beziworld\Infakt\Data;

/**
 * Status of an asynchronous inFakt task (invoice creation or payment registration).
 *
 * processing_code: 100 accepted, 120 queued, 140 processing, 200 / 201 done, 422 failed.
 */
final readonly class Task
{
    /**
     * @param array<array-key, mixed> $errors
     */
    public function __construct(
        public string $reference,
        public int $code,
        public ?string $description,
        public ?string $invoiceUuid,
        public array $errors = [],
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data, ?string $reference = null): self
    {
        return new self(
            reference: is_string($data['invoice_task_reference_number'] ?? null) ? $data['invoice_task_reference_number'] : ($reference ?? ''),
            code: is_numeric($data['processing_code'] ?? null) ? (int) $data['processing_code'] : 0,
            description: is_string($data['processing_description'] ?? null) ? $data['processing_description'] : null,
            invoiceUuid: is_string($data['invoice_uuid'] ?? null) ? $data['invoice_uuid'] : null,
            errors: is_array($data['invoice_errors'] ?? null) ? $data['invoice_errors'] : [],
        );
    }

    public function isPending(): bool
    {
        return in_array($this->code, [100, 120, 140], true);
    }

    public function isDone(): bool
    {
        return $this->code === 200 || $this->code === 201;
    }

    public function isFailed(): bool
    {
        return ! $this->isPending() && ! $this->isDone();
    }
}
