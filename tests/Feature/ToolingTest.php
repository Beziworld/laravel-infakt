<?php

declare(strict_types=1);

use Beziworld\Infakt\Data\CorrectionRequest;
use Beziworld\Infakt\Data\InvoiceRequest;
use Beziworld\Infakt\Data\Service;
use Beziworld\Infakt\Exceptions\ApiException;
use Beziworld\Infakt\Facades\Infakt;
use Beziworld\Infakt\InfaktClient;
use Beziworld\Infakt\Support\HttpLogger;
use Beziworld\Infakt\Support\RetryPolicy;
use Beziworld\Infakt\Testing\InfaktFake;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\AssertionFailedError;

beforeEach(function (): void {
    config()->set('infakt.retry.sleep', 1);
});

function toolingInvoiceRequest(): InvoiceRequest
{
    return new InvoiceRequest([new Service('Usługa', unitNetPrice: 10000)], clientId: 17165);
}

it('retries transient failures of reads', function (): void {
    Http::fake([INFAKT . '/invoices/u1.json' => Http::sequence()
        ->push(['error' => 'API rate limit exceeded. Try again in 60 seconds.'], 429)
        ->push([], 503)
        ->push(['uuid' => 'u1', 'number' => '1/2026'])]);

    expect(Infakt::invoice('u1')->number)->toBe('1/2026');

    Http::assertSentCount(3);
});

it('retries task status polling', function (): void {
    Http::fake([
        INFAKT . '/async/invoices.json' => Http::response(['invoice_task_reference_number' => 'ref-1', 'processing_code' => 100], 201),
        INFAKT . '/async/invoices/status/ref-1.json' => Http::sequence()->push([], 502)->push(['processing_code' => 201, 'invoice_uuid' => 'u1']),
        INFAKT . '/invoices/u1.json' => Http::response(['uuid' => 'u1']),
    ]);

    expect(Infakt::createInvoice(toolingInvoiceRequest())->uuid)->toBe('u1');

    Http::assertSentCount(4);
});

it('never retries creating documents, e-mails or KSeF submissions', function (string $operation): void {
    Http::fake([INFAKT . '/*' => Http::response([], 503)]);

    $call = match ($operation) {
        'invoice' => fn() => Infakt::createInvoiceAsync(toolingInvoiceRequest()),
        'correction' => fn() => Infakt::createCorrection(new CorrectionRequest('1/2026', [[new Service('x', 100), new Service('x', 90)]])),
        'e-mail' => fn() => Infakt::sendByEmail('u1'),
        'KSeF' => fn() => Infakt::sendToKsef('u1'),
        default => fn() => Infakt::createClient(['company_name' => 'ACME']),
    };

    expect($call)->toThrow(ApiException::class, 'HTTP status 503');

    Http::assertSentCount(1);
})->with(['invoice', 'correction', 'e-mail', 'KSeF', 'client']);

it('does not retry client errors', function (): void {
    Http::fake([INFAKT . '/*' => Http::response(['error' => 'Nie znaleziono'], 404)]);

    expect(fn() => Infakt::invoice('x'))->toThrow(ApiException::class, 'Nie znaleziono');

    Http::assertSentCount(1);
});

it('gives up after the configured attempts', function (): void {
    config()->set('infakt.retry.attempts', 2);
    Http::fake([INFAKT . '/*' => Http::response([], 500)]);

    expect(fn() => Infakt::ksefStatus('u1'))->toThrow(ApiException::class, 'HTTP status 500');

    Http::assertSentCount(2);
});

it('can disable retrying', function (): void {
    config()->set('infakt.retry.attempts', 1);
    Http::fake([INFAKT . '/*' => Http::response([], 500)]);

    expect(fn() => Infakt::pdf('u1'))->toThrow(ApiException::class);

    Http::assertSentCount(1);
});

it('retries connection errors and wraps the last one', function (): void {
    Http::fake([INFAKT . '/*' => fn() => throw new ConnectionException('timed out')]);

    expect(fn() => Infakt::invoice('u1'))->toThrow(ApiException::class, 'Could not connect to inFakt');
});

it('classifies transient failures', function (): void {
    expect(RetryPolicy::isTransient(new ConnectionException('x')))->toBeTrue()
        ->and(RetryPolicy::isTransient(new RuntimeException('x')))->toBeFalse();
});

it('logs requests to the configured channel without credentials', function (): void {
    config()->set('infakt.log.channel', 'infakt-test');
    $logger = Mockery::mock(Psr\Log\LoggerInterface::class);
    $logger->shouldReceive('log')->once()->withArgs(fn(string $level, string $message, array $context): bool => $level === 'info'
        && $message === 'inFakt API request'
        && $context['method'] === 'GET'
        && $context['url'] === INFAKT . '/invoices/u1.json'
        && $context['status'] === 200
        && is_int($context['duration_ms'])
        && ! str_contains(json_encode($context, JSON_THROW_ON_ERROR), 'key-123'));
    Log::shouldReceive('channel')->with('infakt-test')->andReturn($logger);
    Http::fake([INFAKT . '/*' => Http::response(['uuid' => 'u1'])]);

    app()->forgetInstance(InfaktClient::class);
    Infakt::clearResolvedInstances();

    expect(Infakt::invoice('u1')->uuid)->toBe('u1');
});

it('masks credential-like query parameters in logged URLs', function (): void {
    expect(HttpLogger::maskedUrl('https://user:pw@api.test/v1/x?api_key=abc&page=2&access_token=t'))
        ->toBe('https://api.test/v1/x?api_key=***&page=2&access_token=***')
        ->and(HttpLogger::maskedUrl('https://api.test/v1/x'))->toBe('https://api.test/v1/x');
});

it('adds a section to the about command', function (): void {
    Artisan::call('about', ['--only' => 'infakt', '--json' => true]);

    $about = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($about['in_fakt'])->toMatchArray(['environment' => 'production', 'webhooks' => '/infakt/webhook', 'log_channel' => 'none'])
        ->and(json_encode($about, JSON_THROW_ON_ERROR))->not->toContain('key-123')
        ->and(json_encode($about, JSON_THROW_ON_ERROR))->not->toContain('whsec-test');
});

it('pings the API', function (): void {
    Infakt::fake();

    $this->artisan('infakt:ping')->expectsOutputToContain('1 invoices on the account')->assertSuccessful();

    Infakt::assertSent(fn(Request $request): bool => str_contains($request->url(), 'invoices.json?offset=0&limit=1'));
});

it('reports a failed ping', function (): void {
    Http::fake([INFAKT . '/*' => Http::response(['error' => 'Klucz API który podałeś jest nieprawidłowy.'], 401)]);

    $this->artisan('infakt:ping')->expectsOutputToContain('Klucz API')->assertFailed();
});

it('fakes the whole invoicing flow', function (): void {
    Infakt::fake();

    $invoice = Infakt::createInvoice(toolingInvoiceRequest(), sendToKsef: true);
    $correction = Infakt::createCorrection(new CorrectionRequest($invoice->number ?? '', [[new Service('Usługa', 10000), new Service('Usługa', 8000)]]));

    expect($invoice->uuid)->toBe(InfaktFake::INVOICE_UUID)
        ->and(Infakt::sendToKsef($correction->uuid)->isPending())->toBeTrue()
        ->and(Infakt::ksefStatus($correction->uuid)->ksefNumber)->toBe(InfaktFake::KSEF_NUMBER)
        ->and(Infakt::ksefXml($invoice->uuid))->toContain('<Faktura/>')
        ->and(Infakt::pdf($invoice->uuid))->toStartWith('%PDF')
        ->and(Infakt::invoices()['total'])->toBe(1)
        ->and(Infakt::markAsPaid($invoice->uuid)->isDone())->toBeTrue()
        ->and($correction->isCorrection())->toBeTrue();

    Infakt::sendByEmail($invoice->uuid);

    Infakt::assertInvoiceCreated(fn(array $body): bool => $body['client_id'] === 17165);
    Infakt::assertCorrectionCreated(fn(array $body): bool => $body['corrected_invoice_number'] === '1/10/2026');
    Infakt::assertSentToKsef();
    Infakt::assertSentToKsef($correction->uuid);
    Infakt::assertSent(fn(Request $request): bool => $request->hasHeader('X-inFakt-ApiKey'));
    Infakt::assertSentCount(12);
});

it('creates fake clients and lists them', function (): void {
    Infakt::fake();

    expect(Infakt::createClient(['company_name' => 'ACME'])['id'])->toBe(17165)
        ->and(Infakt::clients())->toHaveCount(1);
});

it('accepts response overrides', function (): void {
    Infakt::fake(['ksef2/documents/*/status.json' => ['status' => 'error', 'status_description' => 'Odrzucona']]);

    expect(Infakt::ksefStatus('u1')->isFailed())->toBeTrue();
});

it('fails assertions when nothing matches', function (): void {
    Infakt::fake();
    Infakt::assertNothingSent();
    Infakt::assertNotSent();

    expect(fn() => Infakt::assertInvoiceCreated())->toThrow(AssertionFailedError::class)
        ->and(fn() => Infakt::assertCorrectionCreated())->toThrow(AssertionFailedError::class)
        ->and(fn() => Infakt::assertSentToKsef('u1'))->toThrow(AssertionFailedError::class);
});

it('does not treat an invoice created without the KSeF flag as submitted', function (): void {
    Infakt::fake();
    Infakt::createInvoiceAsync(toolingInvoiceRequest());

    Infakt::assertInvoiceCreated();
    expect(fn() => Infakt::assertSentToKsef())->toThrow(AssertionFailedError::class);
});

it('ignores requests to other services in assertions', function (): void {
    Infakt::fake();
    Http::fake(['https://other.test/*' => Http::response([])]);
    Http::get('https://other.test/ping');

    Infakt::assertNothingSent();
});
