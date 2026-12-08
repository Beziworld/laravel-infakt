<?php

declare(strict_types=1);

namespace Beziworld\Infakt;

use Beziworld\Infakt\Data\CorrectionRequest;
use Beziworld\Infakt\Data\Invoice;
use Beziworld\Infakt\Data\InvoiceRequest;
use Beziworld\Infakt\Data\KsefStatus;
use Beziworld\Infakt\Data\Task;
use Beziworld\Infakt\Exceptions\ApiException;
use Beziworld\Infakt\Support\HttpLogger;
use DateTimeInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Response;
use Psr\Log\LoggerInterface;

/**
 * Client of the inFakt API v3.
 */
class InfaktClient
{
    public function __construct(
        private readonly HttpFactory $http,
        private readonly InfaktConfig $config,
        private readonly ?LoggerInterface $logger = null,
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
        return $this->startInvoiceTask($request->toArray(), $sendToKsef);
    }

    /**
     * Creates a pro forma invoice and waits until inFakt has processed it. Pro forma invoices are never sent to KSeF.
     *
     * @throws ApiException When the task fails or is not finished within the polling limit.
     */
    public function createProforma(InvoiceRequest $request): Invoice
    {
        $task = $this->wait($this->startInvoiceTask(['kind' => 'proforma'] + $request->toArray(), false));

        return $this->invoice($task->invoiceUuid ?? throw ApiException::taskFailed([], 'no invoice uuid in the finished task'));
    }

    /**
     * Issues a corrective invoice; with $sendToKsef it is submitted to KSeF right after it is created.
     */
    public function createCorrection(CorrectionRequest $request, bool $sendToKsef = false): Invoice
    {
        return Invoice::fromArray($this->json($this->send(
            'POST',
            'corrective_invoices.json',
            $sendToKsef ? ['send_to_ksef' => 'true'] : [],
            ['corrective_invoice' => $request->toArray()],
        )));
    }

    public function correction(string $uuid): Invoice
    {
        return Invoice::fromArray($this->json($this->send('GET', 'corrective_invoices/' . rawurlencode($uuid) . '.json')));
    }

    /**
     * Corrective invoices, with the same filters as invoices().
     *
     * @param array<string, scalar> $filters
     * @return array{items: list<Invoice>, total: int}
     */
    public function corrections(array $filters = [], int $offset = 0, int $limit = 25): array
    {
        return $this->page('corrective_invoices.json', $filters, $offset, $limit);
    }

    /**
     * PDF of a corrective invoice.
     */
    public function correctionPdf(string $uuid, string $documentType = 'original', string $locale = 'pl'): string
    {
        return $this->send('GET', 'corrective_invoices/' . rawurlencode($uuid) . '/pdf.json', ['document_type' => $documentType, 'locale' => $locale])->body();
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
     * VAT and pro forma invoices (narrow with ['q[kind_eq]' => 'proforma']); corrective invoices are listed by corrections().
     *
     * @param array<string, scalar> $filters Ransack filters, e.g. ['q[invoice_date_gteq]' => '2026-11-01', 'q[status_eq]' => 'sent'].
     * @return array{items: list<Invoice>, total: int}
     */
    public function invoices(array $filters = [], int $offset = 0, int $limit = 25): array
    {
        return $this->page('invoices.json', $filters, $offset, $limit);
    }

    /**
     * Invoices issued between the two dates (inclusive), optionally narrowed with other filters,
     * e.g. ['q[kind_eq]' => 'proforma'] or ['q[paid_date_null]' => true] for unpaid ones.
     *
     * @param array<string, scalar> $filters
     * @return array{items: list<Invoice>, total: int}
     */
    public function invoicesIssuedBetween(DateTimeInterface $from, DateTimeInterface $to, array $filters = [], int $offset = 0, int $limit = 25): array
    {
        return $this->invoices([
            'q[invoice_date_gteq]' => $from->format('Y-m-d'),
            'q[invoice_date_lteq]' => $to->format('Y-m-d'),
        ] + $filters, $offset, $limit);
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
     * Queues the invoice for submission to KSeF; the result arrives later, see ksefStatus() or the webhook events.
     * Works for VAT, advance, final and corrective invoices; pro forma invoices are not sent to KSeF.
     */
    public function sendToKsef(string $uuid): KsefStatus
    {
        return KsefStatus::fromArray($this->json($this->send('POST', 'ksef2/documents/' . rawurlencode($uuid) . '/send.json', body: [])));
    }

    /**
     * Current KSeF submission state of the invoice, including the KSeF number once accepted.
     */
    public function ksefStatus(string $uuid): KsefStatus
    {
        return KsefStatus::fromArray($this->json($this->send('GET', 'ksef2/documents/' . rawurlencode($uuid) . '/status.json')));
    }

    /**
     * Structured FA XML of the invoice: the copy stored in KSeF when the invoice has a KSeF number.
     */
    public function ksefXml(string $uuid): string
    {
        return $this->send('GET', 'ksef2/documents/' . rawurlencode($uuid) . '/download_xml.json')->body();
    }

    /**
     * Whether the account is connected to KSeF (the connection itself is configured in the inFakt application).
     */
    public function ksefConnected(): bool
    {
        return ($this->json($this->send('GET', 'ksef2/integration.json'))['active'] ?? false) === true;
    }

    /**
     * @param array<string, mixed> $invoice
     */
    private function startInvoiceTask(array $invoice, bool $sendToKsef): Task
    {
        // The API reads send_to_ksef of the asynchronous endpoint from the query string only.
        return Task::fromArray($this->json($this->send(
            'POST',
            'async/invoices.json',
            $sendToKsef ? ['send_to_ksef' => 'true'] : [],
            ['invoice' => $invoice],
        )));
    }

    /**
     * @param array<string, scalar> $filters
     * @return array{items: list<Invoice>, total: int}
     */
    private function page(string $path, array $filters, int $offset, int $limit): array
    {
        $payload = $this->json($this->send('GET', $path, $filters + ['offset' => $offset, 'limit' => min(100, max(1, $limit))]));
        $meta = is_array($payload['metainfo'] ?? null) ? $payload['metainfo'] : [];

        return [
            'items' => array_values(array_map(Invoice::fromArray(...), array_filter(is_array($payload['entities'] ?? null) ? $payload['entities'] : [], is_array(...)))),
            'total' => is_numeric($meta['total_count'] ?? null) ? (int) $meta['total_count'] : 0,
        ];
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

        $request = $this->http
            ->createPendingRequest()
            ->baseUrl($this->config->apiUrl() . '/')
            ->withHeaders(['X-inFakt-ApiKey' => $this->config->apiKey])
            ->acceptJson()
            ->timeout($this->config->timeout)
            ->withUserAgent('beziworld-laravel-infakt/1.0');

        if ($this->logger !== null) {
            $request->withMiddleware(HttpLogger::middleware($this->logger, 'inFakt'));
        }

        // Only reads are repeated: the API has no idempotency key, so a repeated POST could create a second
        // document, send a second e-mail or queue a second KSeF submission, and DELETE is not retried either.
        if ($method === 'GET') {
            $request = $this->config->retryPolicy()->apply($request);
        }

        try {
            $response = $request->send($method, $path, $options);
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
