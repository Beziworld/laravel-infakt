<?php

declare(strict_types=1);

namespace Beziworld\Infakt\Testing;

use Beziworld\Infakt\InfaktConfig;
use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Assert as PHPUnit;

/**
 * Test double for applications that use the inFakt client.
 *
 * It works at the HTTP layer: it registers canned inFakt responses on the
 * application's HTTP client factory, so the real client, its task polling and
 * its data objects run unchanged while no request leaves the test. Assertions
 * inspect only the requests sent to the inFakt production and sandbox hosts.
 */
final class InfaktFake
{
    public const string INVOICE_UUID = '9bdc76fd-7a02-42ec-a4a3-42bc867b9a9f';

    public const string KSEF_NUMBER = '5261040828-20261002-0A1B2C3D4E5F-6A';

    public function __construct(private readonly HttpFactory $http) {}

    /**
     * Registers the canned responses.
     *
     * @param array<string, array<array-key, mixed>|string|PromiseInterface|Response|(Closure(Request): mixed)> $responses
     *        Overrides keyed by an API path pattern relative to /api/v3, such as "invoices/*.json" or
     *        "ksef2/documents/*\/status.json". An array becomes a JSON response with HTTP 200 (201 for
     *        creating documents and tasks), a string a plain body with HTTP 200.
     */
    public function fake(array $responses = []): self
    {
        $stubs = [];

        foreach ($responses + self::defaults() as $path => $response) {
            foreach ([InfaktConfig::SANDBOX_URL, InfaktConfig::PRODUCTION_URL] as $host) {
                $stubs[$host . '/' . ltrim($path, '/')] = match (true) {
                    is_array($response) => HttpFactory::response($response, self::createsResource($path) ? 201 : 200),
                    is_string($response) => HttpFactory::response($response),
                    default => $response,
                };
            }
        }

        $this->http->fake($stubs);

        return $this;
    }

    /**
     * Asserts that at least one inFakt request matched the callback.
     *
     * @param (Closure(Request): bool)|null $callback
     */
    public function assertSent(?Closure $callback = null): void
    {
        PHPUnit::assertTrue($this->recorded($callback)->isNotEmpty(), 'No matching inFakt request was sent.');
    }

    /**
     * @param (Closure(Request): bool)|null $callback
     */
    public function assertNotSent(?Closure $callback = null): void
    {
        PHPUnit::assertTrue($this->recorded($callback)->isEmpty(), 'An unexpected inFakt request was sent.');
    }

    public function assertSentCount(int $count): void
    {
        PHPUnit::assertCount($count, $this->recorded(), sprintf('Expected %d inFakt requests, %d were sent.', $count, $this->recorded()->count()));
    }

    public function assertNothingSent(): void
    {
        $this->assertSentCount(0);
    }

    /**
     * Asserts that an invoice (VAT or pro forma) was created, optionally matching the "invoice" object of the body.
     *
     * @param (Closure(array<array-key, mixed>): bool)|null $callback
     */
    public function assertInvoiceCreated(?Closure $callback = null): void
    {
        $this->assertSent(static fn(Request $request): bool => $request->method() === 'POST'
            && in_array(self::path($request), ['/api/v3/async/invoices.json', '/api/v3/invoices.json'], true)
            && ($callback === null || $callback(self::document($request, 'invoice'))));
    }

    /**
     * Asserts that a corrective invoice was created, optionally matching the "corrective_invoice" object of the body.
     *
     * @param (Closure(array<array-key, mixed>): bool)|null $callback
     */
    public function assertCorrectionCreated(?Closure $callback = null): void
    {
        $this->assertSent(static fn(Request $request): bool => $request->method() === 'POST'
            && in_array(self::path($request), ['/api/v3/async/corrective_invoices.json', '/api/v3/corrective_invoices.json'], true)
            && ($callback === null || $callback(self::document($request, 'corrective_invoice'))));
    }

    /**
     * Asserts that an invoice was submitted to KSeF: the given existing one, or any one, including documents
     * created with the send_to_ksef flag.
     */
    public function assertSentToKsef(?string $uuid = null): void
    {
        $this->assertSent(static function (Request $request) use ($uuid): bool {
            if ($request->method() !== 'POST') {
                return false;
            }

            $path = self::path($request);

            if ($uuid !== null) {
                return $path === '/api/v3/ksef2/documents/' . rawurlencode($uuid) . '/send.json';
            }

            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return preg_match('#^/api/v3/ksef2/documents/[^/]+/send\.json$#', $path) === 1
                || (($query['send_to_ksef'] ?? null) === 'true' && ! str_starts_with($path, '/api/v3/ksef2/'));
        });
    }

    /**
     * Requests sent to inFakt, optionally filtered by the callback.
     *
     * @param (Closure(Request): bool)|null $callback
     * @return Collection<int, Request>
     */
    public function recorded(?Closure $callback = null): Collection
    {
        $hosts = array_map(static fn(string $url): mixed => parse_url($url, PHP_URL_HOST), [InfaktConfig::SANDBOX_URL, InfaktConfig::PRODUCTION_URL]);

        return $this->http->recorded()
            ->map(static fn(array $pair): Request => $pair[0])
            ->filter(static fn(Request $request): bool => in_array(parse_url($request->url(), PHP_URL_HOST), $hosts, true)
                && ($callback === null || $callback($request)))
            ->values();
    }

    /**
     * Default responses, ordered from the most specific pattern, because the first matching pattern wins.
     *
     * @return array<string, array<array-key, mixed>|string|(Closure(Request): PromiseInterface)>
     */
    private static function defaults(): array
    {
        $invoice = [
            'id' => 34701,
            'uuid' => self::INVOICE_UUID,
            'kind' => 'vat',
            'number' => '1/10/2026',
            'status' => 'draft',
            'currency' => 'PLN',
            'net_price' => 100000,
            'tax_price' => 23000,
            'gross_price' => 123000,
            'paid_price' => 0,
            'left_to_pay' => 123000,
            'invoice_date' => '2026-10-02',
            'payment_date' => '2026-10-16',
            'paid_date' => null,
            'client_company_name' => 'Testowa Firma sp. z o.o.',
            'ksef_number' => null,
            'ksef_data' => null,
        ];
        $correction = ['id' => 34702, 'uuid' => 'f1e2d3c4-b5a6-4789-8a9b-0c1d2e3f4a5b', 'kind' => 'correction', 'parent_id' => 34701, 'number' => '1/KOR/10/2026', 'gross_price' => -24600] + $invoice;
        $ksef = static fn(string $status, ?string $number): array => [
            'request_uuid' => '7d6c5b4a-3e2f-4a1b-9c8d-0e1f2a3b4c5d',
            'invoice_uuid' => self::INVOICE_UUID,
            'invoice_kind' => 'vat',
            'ksef_number' => $number,
            'status' => $status,
            'status_description' => null,
            'timestamps' => ['request_created_at' => '2026-10-02 12:00:00 +0200', 'request_finished_at' => null],
        ];
        $page = static fn(array $entity): array => ['metainfo' => ['count' => 1, 'total_count' => 1], 'entities' => [$entity]];
        $byMethod = static fn(array $created, array $read): Closure => static fn(Request $request): PromiseInterface => $request->method() === 'POST'
            ? HttpFactory::response($created, 201)
            : HttpFactory::response($read);

        return [
            'async/*/status/*' => ['processing_code' => 201, 'processing_description' => 'Faktura stworzona', 'invoice_uuid' => self::INVOICE_UUID],
            'async/invoices/*/paid.json' => ['invoice_task_reference_number' => 'fake-paid-task', 'processing_code' => 100],
            'async/invoices.json*' => ['invoice_task_reference_number' => 'fake-invoice-task', 'processing_code' => 100],
            'ksef2/documents/*/send.json*' => $ksef('pending', null),
            'ksef2/documents/*/status.json' => $ksef('success', self::KSEF_NUMBER),
            'ksef2/documents/*/download_xml.json' => '<?xml version="1.0" encoding="UTF-8"?><Faktura/>',
            'ksef2/integration.json' => ['active' => true, 'costs_last_fetched_at' => null, 'incomes_last_fetched_at' => null, 'last_check_at' => null],
            'corrective_invoices/*/pdf.json*' => '%PDF-1.4 fake',
            'corrective_invoices/*.json*' => $correction,
            'corrective_invoices.json*' => $byMethod($correction, $page($correction)),
            'invoices/*/pdf.json*' => '%PDF-1.4 fake',
            'invoices/*/deliver_via_email.json' => [],
            'invoices/*.json*' => $invoice,
            'invoices.json*' => $byMethod($invoice, $page($invoice)),
            'clients.json*' => $byMethod(['id' => 17165, 'company_name' => 'Testowa Firma sp. z o.o.'], $page(['id' => 17165, 'company_name' => 'Testowa Firma sp. z o.o.'])),
        ];
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function document(Request $request, string $key): array
    {
        $document = $request->data()[$key] ?? null;

        return is_array($document) ? $document : [];
    }

    private static function path(Request $request): string
    {
        $path = parse_url($request->url(), PHP_URL_PATH);

        return is_string($path) ? $path : '';
    }

    private static function createsResource(string $path): bool
    {
        return in_array($path, ['async/invoices.json*', 'async/invoices/*/paid.json'], true);
    }
}
