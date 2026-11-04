<?php

declare(strict_types=1);

namespace Beziworld\Infakt\Data;

use DateTimeInterface;
use InvalidArgumentException;

/**
 * Input of the invoice creation task.
 *
 * Either reference an existing client by id or give the buyer data inline.
 */
final readonly class InvoiceRequest
{
    /**
     * @param list<Service> $services
     * @param string $clientKind "other_business" (company), "self_employed" or "private_person".
     * @param array<string, mixed> $attributes Other invoice fields, e.g. ['split_payment' => true, 'sale_type' => 'service'].
     */
    public function __construct(
        public array $services,
        public ?int $clientId = null,
        public ?string $clientCompanyName = null,
        public ?string $clientFirstName = null,
        public ?string $clientLastName = null,
        public ?string $clientTaxCode = null,
        public ?string $clientStreet = null,
        public ?string $clientStreetNumber = null,
        public ?string $clientFlatNumber = null,
        public ?string $clientPostCode = null,
        public ?string $clientCity = null,
        public string $clientCountry = 'PL',
        public string $clientKind = 'other_business',
        public string $paymentMethod = 'transfer',
        public ?DateTimeInterface $invoiceDate = null,
        public ?DateTimeInterface $saleDate = null,
        public ?DateTimeInterface $paymentDate = null,
        public string $currency = 'PLN',
        public ?string $notes = null,
        public array $attributes = [],
    ) {
        if ($services === []) {
            throw new InvalidArgumentException('An invoice needs at least one service.');
        }

        if ($clientId === null && $clientCompanyName === null && $clientLastName === null) {
            throw new InvalidArgumentException('Give a client id, a company name or the name of a private person.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $client = $this->clientId !== null ? ['client_id' => $this->clientId] : [
            'client_business_activity_kind' => $this->clientKind,
            'client_company_name' => $this->clientCompanyName,
            'client_first_name' => $this->clientFirstName,
            'client_last_name' => $this->clientLastName,
            'client_tax_code' => $this->clientTaxCode,
            'client_street' => $this->clientStreet,
            'client_street_number' => $this->clientStreetNumber,
            'client_flat_number' => $this->clientFlatNumber,
            'client_post_code' => $this->clientPostCode,
            'client_city' => $this->clientCity,
            'client_country' => strtoupper($this->clientCountry),
        ];

        $invoice = $client + [
            'payment_method' => $this->paymentMethod,
            'currency' => strtoupper($this->currency),
            'invoice_date' => $this->invoiceDate?->format('Y-m-d'),
            'sale_date' => $this->saleDate?->format('Y-m-d'),
            'payment_date' => $this->paymentDate?->format('Y-m-d'),
            'notes' => $this->notes,
            'services' => array_map(static fn(Service $service): array => $service->toArray(), $this->services),
        ];

        return array_filter($invoice, static fn(mixed $value): bool => $value !== null) + $this->attributes;
    }
}
