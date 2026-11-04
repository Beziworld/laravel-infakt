<?php

declare(strict_types=1);

namespace Beziworld\Infakt;

use Beziworld\Infakt\Data\Invoice;
use Beziworld\Infakt\Data\InvoiceRequest;
use Beziworld\Infakt\Data\Task;
use Beziworld\Infakt\Exceptions\ApiException;
use DateTimeInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Response;

/**
 * Client of the inFakt API v3.
 */
class InfaktClient
{
    public function __construct(
        private readonly HttpFactory $http,
        private readonly InfaktConfig $config,
    ) {}

    public function config(): InfaktConfig
    {
        return $this->config;
    }

    /**
     * Creates an invoice and waits until inFakt has processed it.
     *
     * @throws ApiException When the task fails or is not finished within the polling limit.
     */
    public function createInvoice(InvoiceRequest $request, bool $sendToKsef = false): Invoice
    {
        $task = $this->wait($this->createInvoiceAsync($request, $sendToKsef));

        return $this->invoice($task->invoiceUuid ?? throw ApiException::taskFailed([], 'no invoice uuid in the finished task'));
    }

    /**
     * Starts the invoice creation task without waiting; check it later with task().
     */
    public function createInvoiceAsync(InvoiceRequest $request, bool $sendToKsef = false): Task
    {
        return Task::fromArray($this->json($this->send('POST', 'async/invoices.json', body: [
            'invoice' => $request->toArray(),
            'send_to_ksef' => $sendToKsef,
        ])));
    }

    /**
     * Current status of an asynchronous task.
     */
    public function task(string $reference): Task
    {
        return Task::fromArray($this->json($this->send('GET', 'async/invoices/status/' . rawurlencode($reference) . '.json')), $reference);
    }

    public function invoice(string $uuid): Invoice
    {
        return Invoice::fromArray($this->json($this->send('GET', 'invoices/' . rawurlencode($uuid) . '.json')));
    }

    /**
     * Invoices (VAT; pro forma and corrections have separate endpoints).
     *
     * @param array<string, scalar> $filters Ransack filters, e.g. ['q[invoice_date_gteq]' => '2026-11-01', 'q[status_eq]' => 'sent'].
     * @return array{items: list<Invoice>, total: int}
     */
    public function invoices(array $filters = [], int $offset = 0, int $limit = 25): array
    {
        $payload = $this->json($this->send('GET', 'invoices.json', $filters + ['offset' => $offset, 'limit' => min(100, max(1, $limit))]));
        $meta = is_array($payload['metainfo'] ?? null) ? $payload['metainfo'] : [];

        return [
            'items' => array_values(array_map(Invoice::fromArray(...), array_filter(is_array($payload['entities'] ?? null) ? $payload['entities'] : [], is_array(...)))),
            'total' => is_numeric($meta['total_count'] ?? null) ? (int) $meta['total_count'] : 0,
        ];
    }

    public function deleteInvoice(string $uuid): void
    {
        $this->send('DELETE', 'invoices/' . rawurlencode($uuid) . '.json');
    }

    /**
     * PDF of the invoice. Downloading marks the invoice as printed.
     *
     * @param string $documentType "original", "copy", "original_copy", "duplicate", ...
     */
    public function pdf(string $uuid, string $documentType = 'original', string $locale = 'pl'): string
    {
        return $this->send('GET', 'invoices/' . rawurlencode($uuid) . '/pdf.json', ['document_type' => $documentType, 'locale' => $locale])->body();
    }

    /**
     * Marks the invoice as paid and waits for the task to finish.
     */
    public function markAsPaid(string $uuid, ?DateTimeInterface $paidDate = null): Task
    {
        $body = $paidDate !== null ? ['paid_date' => $paidDate->format('Y-m-d')] : [];

        return $this->wait(Task::fromArray($this->json($this->send('POST', 'async/invoices/' . rawurlencode($uuid) . '/paid.json', body: $body))));
    }

    /**
     * Sends the invoice by e-mail to the client address or to the given recipient.
     */
    public function sendByEmail(string $uuid, ?string $recipient = null, string $printType = 'original', string $locale = 'pl', bool $sendCopy = false): void
    {
        $this->send('POST', 'invoices/' . rawurlencode($uuid) . '/deliver_via_email.json', body: array_filter([
            'print_type' => $printType,
            'locale' => $locale,
            'recipient' => $recipient,
            'send_copy' => $sendCopy,
        ], static fn(mixed $value): bool => $value !== null));
    }

    /**
     * @param array<string, scalar> $filters e.g. ['q[nip_eq]' => '5261040828'].
     * @return list<array<array-key, mixed>>
     */
    public function clients(array $filters = [], int $offset = 0, int $limit = 25): array
    {
        $payload = $this->json($this->send('GET', 'clients.json', $filters + ['offset' => $offset, 'limit' => min(100, max(1, $limit))]));

        return array_values(array_filter(is_array($payload['entities'] ?? null) ? $payload['entities'] : [], is_array(...)));
    }

    /**
     * @param array<string, mixed> $client e.g. ['company_name' => 'ACME', 'nip' => '...', 'street' => '...', 'city' => '...', 'postal_code' => '00-001', 'country' => 'PL'].
     * @return array<array-key, mixed>
     */
    public function createClient(array $client): array
    {
        return $this->json($this->send('POST', 'clients.json', body: ['client' => $client]));
    }

    /**
     * Polls a task until it is finished.
     */
    private function wait(Task $task): Task
    {
        for ($attempt = 0; $task->isPending() && $attempt < $this->config->pollAttempts; $attempt++) {
            usleep($this->config->pollIntervalMs * 1000);
            $task = $this->task($task->reference);
        }

        if ($task->isPending()) {
            throw ApiException::taskTimeout($task->reference);
        }

        if ($task->isFailed()) {
            throw ApiException::taskFailed($task->errors, $task->description);
        }

        return $task;
    }

    /**
     * @param array<string, scalar> $query
     * @param array<string, mixed>|null $body
     */
    private function send(string $method, string $path, array $query = [], ?array $body = null): Response
    {
        $options = $query === [] ? [] : ['query' => $query];

        if ($body !== null) {
            $options['json'] = $body === [] ? new \stdClass() : $body;
        }

        try {
            $response = $this->http
                ->createPendingRequest()
                ->baseUrl($this->config->apiUrl() . '/')
                ->withHeaders(['X-inFakt-ApiKey' => $this->config->apiKey])
                ->acceptJson()
                ->timeout($this->config->timeout)
                ->withUserAgent('beziworld-laravel-infakt/1.0')
                ->send($method, $path, $options);
        } catch (ConnectionException $exception) {
            throw ApiException::transport($exception);
        }

        if ($response->failed()) {
            $payload = $response->json();

            throw ApiException::fromResponse(is_array($payload) ? $payload : [], $response->status());
        }

        return $response;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function json(Response $response): array
    {
        $payload = $response->json();

        return is_array($payload) ? $payload : [];
    }
}
