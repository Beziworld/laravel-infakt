<?php

declare(strict_types=1);

use Beziworld\Infakt\Data\InvoiceRequest;
use Beziworld\Infakt\Data\Service;
use Beziworld\Infakt\Exceptions\ApiException;
use Beziworld\Infakt\Exceptions\InvalidConfiguration;
use Beziworld\Infakt\Facades\Infakt;
use Beziworld\Infakt\InfaktConfig;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

const INFAKT = 'https://api.infakt.pl/api/v3';

function invoiceRequest(): InvoiceRequest
{
    return new InvoiceRequest(
        services: [new Service('Usługa programistyczna', unitNetPrice: 100000, quantity: 2, attributes: ['gtu_id' => 12])],
        clientCompanyName: 'ACME Sp. z o.o.',
        clientTaxCode: '5261040828',
        clientStreet: 'Prosta',
        clientStreetNumber: '1',
        clientPostCode: '00-001',
        clientCity: 'Warszawa',
        paymentDate: new DateTimeImmutable('2026-11-18'),
    );
}

it('creates an invoice and waits for the task', function (): void {
    Http::fake([
        INFAKT . '/async/invoices.json*' => Http::response(['invoice_task_reference_number' => 'ref-1', 'processing_code' => 100], 201),
        INFAKT . '/async/invoices/status/ref-1.json' => Http::sequence()
            ->push(['processing_code' => 140, 'processing_description' => 'processing'])
            ->push(['processing_code' => 201, 'invoice_uuid' => 'uuid-1']),
        INFAKT . '/invoices/uuid-1.json' => Http::response([
            'uuid' => 'uuid-1', 'id' => 5, 'number' => '1/11/2026', 'status' => 'draft', 'net_price' => 200000, 'tax_price' => 46000,
            'gross_price' => 246000, 'left_to_pay' => 246000, 'currency' => 'PLN', 'invoice_date' => '2026-11-04', 'payment_date' => '2026-11-18',
            'client_company_name' => 'ACME Sp. z o.o.',
        ]),
    ]);

    $invoice = Infakt::createInvoice(invoiceRequest(), sendToKsef: true);

    expect($invoice->uuid)->toBe('uuid-1')
        ->and($invoice->grossPrice)->toBe(246000)
        ->and($invoice->paymentDate?->toDateString())->toBe('2026-11-18')
        ->and($invoice->isPaid())->toBeFalse();

    Http::assertSent(fn(Request $request): bool => $request->hasHeader('X-inFakt-ApiKey', 'key-123')
        && str_ends_with($request->url(), '/async/invoices.json?send_to_ksef=true')
        && ! array_key_exists('send_to_ksef', $request->data())
        && ($request['invoice'] ?? null) === [
            'client_business_activity_kind' => 'other_business',
            'client_company_name' => 'ACME Sp. z o.o.',
            'client_tax_code' => '5261040828',
            'client_street' => 'Prosta',
            'client_street_number' => '1',
            'client_post_code' => '00-001',
            'client_city' => 'Warszawa',
            'client_country' => 'PL',
            'payment_method' => 'transfer',
            'currency' => 'PLN',
            'payment_date' => '2026-11-18',
            'services' => [['name' => 'Usługa programistyczna', 'tax_symbol' => '23', 'quantity' => 2.0, 'unit' => 'szt.', 'unit_net_price' => 100000, 'gtu_id' => 12]],
        ]);
});

it('reports failed tasks with field errors', function (): void {
    Http::fake([
        INFAKT . '/async/invoices.json' => Http::response(['invoice_task_reference_number' => 'ref-2', 'processing_code' => 100], 201),
        INFAKT . '/async/invoices/status/ref-2.json' => Http::response(['processing_code' => 422, 'invoice_errors' => ['client_tax_code' => ['jest nieprawidłowy']]]),
    ]);

    try {
        Infakt::createInvoice(invoiceRequest());
        test()->fail('Expected exception was not thrown.');
    } catch (ApiException $exception) {
        expect($exception->errors())->toBe(['client_tax_code' => ['jest nieprawidłowy']])
            ->and($exception->getMessage())->toBe('inFakt task failed: client_tax_code: jest nieprawidłowy');
    }
});

it('gives up polling after the configured attempts', function (): void {
    Http::fake([
        INFAKT . '/async/invoices.json' => Http::response(['invoice_task_reference_number' => 'ref-3', 'processing_code' => 100], 201),
        INFAKT . '/async/invoices/status/ref-3.json' => Http::response(['processing_code' => 120]),
    ]);

    expect(fn() => Infakt::createInvoice(invoiceRequest()))->toThrow(ApiException::class, 'still being processed');
});

it('starts tasks without waiting', function (): void {
    Http::fake([
        INFAKT . '/async/invoices.json' => Http::response(['invoice_task_reference_number' => 'ref-4', 'processing_code' => 100], 201),
        INFAKT . '/async/invoices/status/ref-4.json' => Http::response(['processing_code' => 201, 'invoice_uuid' => 'u']),
    ]);

    $task = Infakt::createInvoiceAsync(invoiceRequest());

    expect($task->isPending())->toBeTrue()
        ->and(Infakt::task('ref-4')->isDone())->toBeTrue()
        ->and(Infakt::task('ref-4')->invoiceUuid)->toBe('u');
});

it('lists, downloads, pays, e-mails and deletes invoices', function (): void {
    Http::fake([
        INFAKT . '/invoices.json*' => Http::response(['metainfo' => ['count' => 1, 'total_count' => 37], 'entities' => [['uuid' => 'u1', 'number' => '1/2026', 'gross_price' => 100]]]),
        INFAKT . '/invoices/u1/pdf.json*' => Http::response('%PDF'),
        INFAKT . '/async/invoices/u1/paid.json' => Http::response(['invoice_task_reference_number' => 'pay-1', 'processing_code' => 100], 201),
        INFAKT . '/async/invoices/status/pay-1.json' => Http::response(['processing_code' => 200]),
        INFAKT . '/invoices/u1/deliver_via_email.json' => Http::response('', 202),
        INFAKT . '/invoices/u1.json' => Http::response('', 204),
    ]);

    $list = Infakt::invoices(['q[status_eq]' => 'sent'], limit: 500);

    expect($list['total'])->toBe(37)
        ->and($list['items'][0]->uuid)->toBe('u1')
        ->and(Infakt::pdf('u1', 'duplicate'))->toBe('%PDF')
        ->and(Infakt::markAsPaid('u1', new DateTimeImmutable('2026-11-05'))->isDone())->toBeTrue();

    Infakt::sendByEmail('u1', 'jan@example.com');
    Infakt::deleteInvoice('u1');

    Http::assertSent(fn(Request $request): bool => str_contains(urldecode($request->url()), 'invoices.json?q[status_eq]=sent&offset=0&limit=100'));
    Http::assertSent(fn(Request $request): bool => str_contains($request->url(), 'pdf.json?document_type=duplicate&locale=pl'));
    Http::assertSent(fn(Request $request): bool => str_ends_with($request->url(), '/paid.json') && $request->data() === ['paid_date' => '2026-11-05']);
    Http::assertSent(fn(Request $request): bool => str_ends_with($request->url(), 'deliver_via_email.json') && ($request['recipient'] ?? null) === 'jan@example.com');
    Http::assertSent(fn(Request $request): bool => $request->method() === 'DELETE');
});

it('manages clients', function (): void {
    Http::fake([INFAKT . '/clients.json*' => Http::sequence()->push(['entities' => [['id' => 1, 'company_name' => 'ACME']]])->push(['id' => 2], 201)]);

    expect(Infakt::clients(['q[nip_eq]' => '5261040828'])[0]['company_name'])->toBe('ACME')
        ->and(Infakt::createClient(['company_name' => 'New', 'country' => 'PL'])['id'])->toBe(2);
});

it('maps api errors', function (): void {
    config()->set('infakt.retry.attempts', 1);
    Http::fake(['*' => Http::sequence()
        ->push(['error' => 'Klucz API który podałeś jest nieprawidłowy.'], 401)
        ->push('', 429),
    ]);

    expect(fn() => Infakt::invoice('x'))->toThrow(ApiException::class, 'Klucz API który podałeś jest nieprawidłowy.')
        ->and(fn() => Infakt::invoice('x'))->toThrow(fn(ApiException $e) => expect($e->isRateLimited())->toBeTrue());
});

it('wraps connection errors', function (): void {
    Http::fake(fn() => throw new ConnectionException('timeout'));
    expect(fn() => Infakt::invoice('x'))->toThrow(ApiException::class, 'Could not connect to inFakt');
});

it('validates input and configuration', function (): void {
    expect(fn() => new Service('x'))->toThrow(InvalidArgumentException::class)
        ->and(fn() => new InvoiceRequest([]))->toThrow(InvalidArgumentException::class)
        ->and(fn() => new InvoiceRequest([new Service('x', 1)]))->toThrow(InvalidArgumentException::class, 'client')
        ->and((new InvoiceRequest([new Service('x', grossPrice: 123)], clientId: 9))->toArray())->toMatchArray(['client_id' => 9])
        ->and(fn() => InfaktConfig::fromArray([]))->toThrow(InvalidConfiguration::class, 'INFAKT_API_KEY')
        ->and(InfaktConfig::fromArray(['api_key' => 'k', 'sandbox' => true])->apiUrl())->toBe('https://api.sandbox-infakt.pl/api/v3');
});
