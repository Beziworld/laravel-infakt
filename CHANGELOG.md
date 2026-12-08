# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.1.0] - 2026-12-08

### Added

- Pro forma invoices (`createProforma()`) and corrective invoices (`createCorrection()`, `correction()`,
  `corrections()`, `correctionPdf()`).
- KSeF submission of existing documents (`sendToKsef()`), status and KSeF number (`ksefStatus()`, `Invoice::$ksef`),
  FA XML (`ksefXml()`) and connection check (`ksefConnected()`).
- Signed webhook route with `WebhookReceived`, `InvoicePaid`, `KsefInvoiceAccepted` and `KsefInvoiceRejected` events.
- `invoicesIssuedBetween()` and payment fields (`paidPrice`, `paidDate`) on invoices.
- `Infakt::fake()` with `assertSent()`, `assertNotSent()`, `assertSentCount()`, `assertNothingSent()`,
  `assertInvoiceCreated()`, `assertCorrectionCreated()` and `assertSentToKsef()` for application tests.
- Retries of connection errors, HTTP 429 and 5xx responses of read-only requests with an exponential delay
  (`infakt.retry`); creating documents, e-mails, payments and KSeF submissions are never retried.
- Optional request logging to a log channel without bodies or credentials (`infakt.log.channel`).
- `infakt:ping` command and an inFakt section in `php artisan about`.

### Fixed

- `send_to_ksef` of asynchronous invoice creation is sent in the query string, where the API reads it.

## [1.0.0] - 2026-11-04

### Added

- Initial release.
