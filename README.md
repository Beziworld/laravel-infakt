# Laravel inFakt

[![tests](https://github.com/beziworld/laravel-infakt/actions/workflows/tests.yml/badge.svg)](https://github.com/beziworld/laravel-infakt/actions/workflows/tests.yml)
[![Latest Version](https://img.shields.io/packagist/v/beziworld/laravel-infakt.svg)](https://packagist.org/packages/beziworld/laravel-infakt)
[![License](https://img.shields.io/packagist/l/beziworld/laravel-infakt.svg)](LICENSE.md)

[inFakt](https://www.infakt.pl) API v3 client for Laravel: invoices (created through the asynchronous task API,
optionally sent to KSeF), pro forma and corrective invoices, KSeF status, number and XML, signed webhooks, PDF,
payments, e-mail delivery and clients.

[Polska wersja dokumentacji](README.pl.md)

## Installation

```bash
composer require beziworld/laravel-infakt
php artisan vendor:publish --tag=infakt-config   # optional
```

```dotenv
INFAKT_API_KEY=your-api-key
INFAKT_SANDBOX=false       # sandbox accounts: https://konto.sandbox-infakt.pl/rejestracja
```

## Issue an invoice

inFakt creates invoices asynchronously. `createInvoice()` starts the task and polls it until the invoice exists:

```php
use Beziworld\Infakt\Data\InvoiceRequest;
use Beziworld\Infakt\Data\Service;
use Beziworld\Infakt\Facades\Infakt;

$invoice = Infakt::createInvoice(new InvoiceRequest(
    services: [
        new Service('Website development', unitNetPrice: 500000, quantity: 1),         // amounts in grosze
        new Service('Hosting 12 months', grossPrice: 61500, taxSymbol: '23', unit: 'usł.'),
    ],
    clientCompanyName: 'ACME Sp. z o.o.',
    clientTaxCode: '5261040828',
    clientStreet: 'Prosta',
    clientStreetNumber: '1',
    clientPostCode: '00-001',
    clientCity: 'Warszawa',
    paymentDate: now()->addDays(14),
), sendToKsef: true);

$invoice->number;       // "1/11/2026"
$invoice->grossPrice;   // 676500 (grosze)

Infakt::sendByEmail($invoice->uuid);
```

In a queued job you can avoid blocking:

```php
$task = Infakt::createInvoiceAsync($request);   // returns immediately
// later
$task = Infakt::task($task->reference);
if ($task->isDone()) {
    $invoice = Infakt::invoice($task->invoiceUuid);
}
```

## Other operations

```php
Infakt::invoices(['q[invoice_date_gteq]' => '2026-11-01'], offset: 0, limit: 100);   // ['items' => [...], 'total' => 37]
Infakt::invoicesIssuedBetween(now()->startOfMonth(), now(), ['q[paid_date_null]' => true]);   // unpaid this month
$invoice->paidPrice; $invoice->leftToPay; $invoice->paidDate;                     // payment state
Infakt::pdf($uuid, 'original');               // binary PDF
Infakt::markAsPaid($uuid, now());             // asynchronous, waited for
Infakt::deleteInvoice($uuid);
Infakt::clients(['q[nip_eq]' => '5261040828']);
Infakt::createClient(['company_name' => 'ACME', 'nip' => '5261040828', 'country' => 'PL']);
```

## Pro forma and corrective invoices

```php
use Beziworld\Infakt\Data\CorrectionRequest;

$proforma = Infakt::createProforma($request);    // kind "proforma", never sent to KSeF

$correction = Infakt::createCorrection(new CorrectionRequest(
    correctedInvoiceNumber: '1/10/2026',
    lines: [[
        new Service('Development', unitNetPrice: 10000),   // line as on the corrected invoice
        new Service('Development', unitNetPrice: 8000),    // line after the correction
    ]],
    reason: 'other',                                       // "mistake" or "other" (return, discount)
    correctedInvoiceUuid: $invoice->uuid,
), sendToKsef: true);

Infakt::corrections(['q[invoice_date_gteq]' => '2026-10-01']);
Infakt::correctionPdf($correction->uuid);
```

The inFakt API has no operation that turns a pro forma into a VAT invoice; issue the VAT invoice with
`createInvoice()`.

## KSeF

inFakt converts invoices to FA(3), submits them to KSeF and stores the KSeF number. The KSeF connection itself is
set up with a certificate in the inFakt application.

```php
Infakt::createInvoice($request, sendToKsef: true);   // submit right after creation
$status = Infakt::sendToKsef($uuid);                 // submit an existing invoice or correction, status "pending"
$status = Infakt::ksefStatus($uuid);                 // pending, sent, success, error, cancelled
$status->isAccepted();                               // true once KSeF accepted it
$status->ksefNumber;                                 // "5261040828-20261002-0A1B2C3D4E5F-6A"
$status->description;                                // rejection reason
Infakt::ksefXml($uuid);                              // FA XML as stored in KSeF
Infakt::ksefConnected();                             // whether the account is connected to KSeF

$invoice = Infakt::invoice($uuid);
$invoice->ksefNumber; $invoice->ksef?->status; $invoice->isInKsef();
```

The inFakt API does not expose the official acknowledgement of receipt (UPO).

## Webhooks

inFakt sends events to a URL configured in the inFakt application (Settings > Other options > Webhooks). Enable the
route, add `https://your-app.example/infakt/webhook` there, press **Verify** (the route answers the verification
code) and store the generated secret:

```dotenv
INFAKT_WEBHOOKS_ENABLED=true
INFAKT_WEBHOOK_SECRET=secret-from-infakt
```

Every event is checked against the `X-Infakt-Signature` HMAC-SHA256 of the raw body; forged requests get HTTP 401.
Authentic events dispatch `WebhookReceived` and, depending on the name, `InvoicePaid`, `KsefInvoiceAccepted` or
`KsefInvoiceRejected` (namespace `Beziworld\Infakt\Events`), each carrying a `WebhookEvent` with `name`, `uuid`,
`retryCounter`, `resource`, `invoiceUuid()` and `ksefStatus()`. inFakt repeats undelivered events with the same
`uuid`, so make listeners idempotent.

```php
Event::listen(KsefInvoiceAccepted::class, function (KsefInvoiceAccepted $e) {
    Order::where('invoice_uuid', $e->event->invoiceUuid())->update(['ksef_number' => $e->event->ksefStatus()?->ksefNumber]);
});
```

## Testing your application

`Infakt::fake()` replaces inFakt responses with canned ones, so the real client, task polling and data objects run
in your tests without network access. Assertions see only requests sent to inFakt.

```php
use Beziworld\Infakt\Facades\Infakt;

Infakt::fake();                                                        // invoice, task done, KSeF accepted, PDF, XML
Infakt::fake(['ksef2/documents/*/status.json' => ['status' => 'error', 'status_description' => 'Rejected']]);

$this->post('/orders/1/invoice');

Infakt::assertInvoiceCreated(fn (array $invoice) => $invoice['client_tax_code'] === '5261040828');
Infakt::assertCorrectionCreated(fn (array $correction) => $correction['correction_reason'] === 'other');
Infakt::assertSentToKsef();                       // any submission, including send_to_ksef on creation
Infakt::assertSentToKsef($uuid);                  // submission of an existing invoice
Infakt::assertSent(fn (Illuminate\Http\Client\Request $request) => $request->method() === 'GET');
Infakt::assertSentCount(3);
Infakt::assertNothingSent();
```

## Reliability and diagnostics

- **Retries:** connection errors, HTTP 429 and 5xx responses of read-only requests (documents, lists, PDF and XML,
  task and KSeF status checks) are retried with an exponential delay (`INFAKT_RETRY_ATTEMPTS=3`,
  `INFAKT_RETRY_SLEEP=200` ms, `1` disables it). Creating documents, sending e-mails, marking as paid and
  submitting to KSeF are never retried: the API has no idempotency key, so a repeat could duplicate them.
- **Logging:** set `INFAKT_LOG_CHANNEL` to a log channel to record the method, URL, status and duration of every
  request. Bodies, headers and the API key are never logged.
- **Health check:** `php artisan infakt:ping` verifies the API key with a read-only request for one invoice.
- **About:** `php artisan about` shows the environment, whether the API key and webhook secret are set, the
  webhook route and the log channel.

## Exceptions

`ApiException` (`errors()` with field messages, `httpStatus()`, `isRateLimited()` for HTTP 429/503) and
`InvalidConfiguration`, both extending `InfaktException`. inFakt allows 300 GET and 150 other requests per minute per
IP address.

## Development

```bash
composer install
composer ci   # pint --test, phpstan (level 8), pest
```

## Author

Created and maintained by **Kamil Ćwiertnia**, [beziworld.eu](https://beziworld.eu).

- E-mail: [biuro@beziworld.eu](mailto:biuro@beziworld.eu)
- Issues: [GitHub issues](https://github.com/beziworld/laravel-infakt/issues)

Need an invoicing or KSeF integration? Get in touch through [beziworld.eu](https://beziworld.eu).

### Other packages by the author

[laravel-fakturownia](https://github.com/beziworld/laravel-fakturownia) ·
[laravel-wfirma](https://github.com/beziworld/laravel-wfirma) ·
[laravel-company-data](https://github.com/beziworld/laravel-company-data) ·
[laravel-nbp](https://github.com/beziworld/laravel-nbp)

## License

MIT. See [LICENSE.md](LICENSE.md). This package is not affiliated with inFakt.
