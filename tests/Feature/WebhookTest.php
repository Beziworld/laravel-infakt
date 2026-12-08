<?php

declare(strict_types=1);

use Beziworld\Infakt\Events\InvoicePaid;
use Beziworld\Infakt\Events\KsefInvoiceAccepted;
use Beziworld\Infakt\Events\KsefInvoiceRejected;
use Beziworld\Infakt\Events\WebhookReceived;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;

const WEBHOOK_SECRET = 'whsec-test';

function postWebhook(string $body, ?string $signature = null): TestResponse
{
    return test()->call('POST', '/infakt/webhook', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_INFAKT_SIGNATURE' => $signature ?? hash_hmac('sha256', $body, WEBHOOK_SECRET),
    ], $body);
}

beforeEach(function (): void {
    Event::fake([WebhookReceived::class, InvoicePaid::class, KsefInvoiceAccepted::class, KsefInvoiceRejected::class]);
});

it('answers the address verification', function (): void {
    postWebhook('{"verification_code":"3e18cd8c"}', '')
        ->assertOk()
        ->assertExactJson(['verification_code' => '3e18cd8c']);

    Event::assertNotDispatched(WebhookReceived::class);
});

it('accepts a signed KSeF event over the raw body', function (): void {
    $body = '{"event":{"name":"send_to_ksef_success","uuid":"5c1d","created_at":"2026-10-02T09:30:45.120Z","retry_counter":1},'
        . '"resource":{"request_uuid":"r1","invoice_uuid":"ee24","invoice_kind":"vat","status":"success","ksef_number":"K-1","status_description":"ok"}}';

    postWebhook($body)->assertOk();

    Event::assertDispatched(WebhookReceived::class, fn(WebhookReceived $e): bool => $e->event->uuid === '5c1d'
        && $e->event->retryCounter === 1
        && $e->event->createdAt?->format('Y-m-d H:i') === '2026-10-02 09:30');
    Event::assertDispatched(KsefInvoiceAccepted::class, fn(KsefInvoiceAccepted $e): bool => $e->event->ksefStatus()?->ksefNumber === 'K-1'
        && $e->event->invoiceUuid() === 'ee24');
    Event::assertNotDispatched(KsefInvoiceRejected::class);
});

it('dispatches paid and rejected events', function (): void {
    postWebhook('{"event":{"name":"invoice_paid","uuid":"e1"},"resource":{"uuid":"inv-1"}}')->assertOk();
    postWebhook('{"event":{"name":"send_to_ksef_error","uuid":"e2"},"resource":{"invoice_uuid":"inv-2","status":"error","status_description":"Błąd sesji"}}')->assertOk();
    postWebhook('{"event":{"name":"draft_invoice_created","uuid":"e3"},"resource":{"uuid":"inv-3"}}')->assertOk();

    Event::assertDispatched(InvoicePaid::class, fn(InvoicePaid $e): bool => $e->event->invoiceUuid() === 'inv-1' && $e->event->ksefStatus() === null);
    Event::assertDispatched(KsefInvoiceRejected::class, fn(KsefInvoiceRejected $e): bool => $e->event->ksefStatus()?->description === 'Błąd sesji');
    Event::assertDispatchedTimes(WebhookReceived::class, 3);
});

it('rejects forged, unsigned and malformed events', function (): void {
    $body = '{"event":{"name":"invoice_paid","uuid":"e1"},"resource":{"uuid":"inv-1"}}';

    postWebhook($body, hash_hmac('sha256', $body, 'other'))->assertStatus(401);
    postWebhook($body, '')->assertStatus(401);
    postWebhook('not json', hash_hmac('sha256', 'not json', WEBHOOK_SECRET))->assertStatus(400);

    config()->set('infakt.webhooks.secret', null);
    postWebhook($body)->assertStatus(401);

    Event::assertNotDispatched(WebhookReceived::class);
});
