<?php

declare(strict_types=1);

namespace Beziworld\Infakt\Data;

use Carbon\CarbonImmutable;

/**
 * Event delivered by an inFakt webhook.
 *
 * inFakt repeats an undelivered event with the same uuid, so listeners should
 * skip uuids they have already processed. Depending on the webhook settings
 * the resource holds the full document or only its identifier.
 */
final readonly class WebhookEvent
{
    /**
     * @param array<array-key, mixed> $resource
     */
    public function __construct(
        public string $name,
        public string $uuid,
        public ?CarbonImmutable $createdAt,
        public int $retryCounter,
        public array $resource,
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $event = is_array($data['event'] ?? null) ? $data['event'] : [];
        $createdAt = is_string($event['created_at'] ?? null) && $event['created_at'] !== '' ? CarbonImmutable::parse($event['created_at']) : null;

        return new self(
            name: is_string($event['name'] ?? null) ? $event['name'] : '',
            uuid: is_string($event['uuid'] ?? null) ? $event['uuid'] : '',
            createdAt: $createdAt,
            retryCounter: is_numeric($event['retry_counter'] ?? null) ? (int) $event['retry_counter'] : 0,
            resource: is_array($data['resource'] ?? null) ? $data['resource'] : [],
        );
    }

    /**
     * UUID of the invoice the event refers to, when present.
     */
    public function invoiceUuid(): ?string
    {
        $uuid = $this->resource['invoice_uuid'] ?? $this->resource['uuid'] ?? null;

        return is_string($uuid) && $uuid !== '' ? $uuid : null;
    }

    /**
     * KSeF submission result carried by the "send_to_ksef_success" and "send_to_ksef_error" events.
     */
    public function ksefStatus(): ?KsefStatus
    {
        return str_starts_with($this->name, 'send_to_ksef_') ? KsefStatus::fromArray($this->resource) : null;
    }
}
