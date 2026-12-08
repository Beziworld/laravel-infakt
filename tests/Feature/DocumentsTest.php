<?php

declare(strict_types=1);

use Beziworld\Infakt\Data\CorrectionRequest;
use Beziworld\Infakt\Data\InvoiceRequest;
use Beziworld\Infakt\Data\KsefStatus;
use Beziworld\Infakt\Data\Service;
use Beziworld\Infakt\Facades\Infakt;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

it('creates a pro forma invoice', function (): void {
    Http::fake([
        INFAKT . '/async/invoices.json' => Http::response(['invoice_task_reference_number' => 'pf-1', 'processing_code' => 100], 201),
        INFAKT . '/async/invoices/status/pf-1.json' => Http::response(['processing_code' => 201, 'invoice_uuid' => 'pf-uuid']),
        INFAKT . '/invoices/pf-uuid.json' => Http::response(['uuid' => 'pf-uuid', 'kind' => 'proforma', 'number' => '1/PF/2026', 'gross_price' => 12300]),
    ]);

    $proforma = Infakt::createProforma(new InvoiceRequest([new Service('Abonament', grossPrice: 12300)], clientId: 7));

    expect($proforma->isProforma())->toBeTrue()
        ->and($proforma->isCorrection())->toBeFalse()
        ->and($proforma->number)->toBe('1/PF/2026');

    Http::assertSent(fn(Request $request): bool => $request->url() === INFAKT . '/async/invoices.json'
        && ($request['invoice']['kind'] ?? null) === 'proforma'
        && ($request['invoice']['client_id'] ?? null) === 7);
});

it('issues a corrective invoice with before and after lines', function (): void {
    Http::fake([INFAKT . '/corrective_invoices.json*' => Http::response([
        'id' => 1004, 'uuid' => 'kor-1', 'parent_id' => 999, 'number' => '1/KOR/10/2026', 'kind' => 'correction', 'status' => 'draft',
        'gross_price' => -2460, 'ksef_data' => ['request_uuid' => 'r1', 'ksef_number' => null, 'status' => 'pending', 'status_description' => null],
    ], 201)]);

    $correction = Infakt::createCorrection(new CorrectionRequest(
        correctedInvoiceNumber: '1/10/2026',
        lines: [[
            new Service('Usługa programistyczna', unitNetPrice: 10000, unit: 'godz.'),
            new Service('Usługa programistyczna', unitNetPrice: 8000, unit: 'godz.'),
        ]],
        correctedInvoiceUuid: '9bdc76fd',
        correctedInvoiceDate: new DateTimeImmutable('2026-10-01'),
        clientId: 1003,
        invoiceDate: new DateTimeImmutable('2026-10-05'),
    ), sendToKsef: true);

    expect($correction->isCorrection())->toBeTrue()
        ->and($correction->parentId)->toBe(999)
        ->and($correction->grossPrice)->toBe(-2460)
        ->and($correction->ksef?->isPending())->toBeTrue()
        ->and($correction->isInKsef())->toBeFalse();

    Http::assertSent(function (Request $request): bool {
        $body = $request['corrective_invoice'];

        return $request->method() === 'POST'
            && str_ends_with($request->url(), '/corrective_invoices.json?send_to_ksef=true')
            && $body['corrected_invoice_number'] === '1/10/2026'
            && $body['corrected_invoice_uuid'] === '9bdc76fd'
            && $body['corrected_invoice_date'] === '2026-10-01'
            && $body['correction_reason'] === 'other'
            && $body['invoice_date'] === '2026-10-05'
            && $body['services'][0]['group'] === 1 && $body['services'][0]['correction'] === false && $body['services'][0]['unit_net_price'] === 10000
            && $body['services'][1]['group'] === 1 && $body['services'][1]['correction'] === true && $body['services'][1]['unit_net_price'] === 8000;
    });
});

it('reads corrective invoices', function (): void {
    Http::fake([
        INFAKT . '/corrective_invoices/kor-1/pdf.json*' => Http::response('%PDF-kor'),
        INFAKT . '/corrective_invoices/kor-1.json' => Http::response(['uuid' => 'kor-1', 'kind' => 'correction']),
        INFAKT . '/corrective_invoices.json*' => Http::response(['metainfo' => ['total_count' => 1], 'entities' => [['uuid' => 'kor-1', 'kind' => 'correction']]]),
    ]);

    expect(Infakt::correction('kor-1')->uuid)->toBe('kor-1')
        ->and(Infakt::corrections(['q[number_eq]' => '1/KOR/10/2026'])['total'])->toBe(1)
        ->and(Infakt::correctionPdf('kor-1'))->toBe('%PDF-kor');
});

it('validates corrections', function (): void {
    $line = [new Service('x', 100), new Service('x', 90)];

    expect(fn() => new CorrectionRequest('', [$line]))->toThrow(InvalidArgumentException::class)
        ->and(fn() => new CorrectionRequest('1/2026', []))->toThrow(InvalidArgumentException::class)
        ->and(fn() => new CorrectionRequest('1/2026', [$line], 'refund'))->toThrow(InvalidArgumentException::class, 'refund')
        ->and((new CorrectionRequest('1/2026', [$line, $line], 'mistake'))->toArray()['services'][3])->toMatchArray(['group' => 2, 'correction' => true]);
});

it('lists invoices issued in a date range', function (): void {
    Http::fake([INFAKT . '/invoices.json*' => Http::response(['metainfo' => ['total_count' => 2], 'entities' => [
        ['uuid' => 'a', 'status' => 'paid', 'paid_price' => 12300, 'paid_date' => '2026-11-03', 'left_to_pay' => 0],
    ]])]);

    $page = Infakt::invoicesIssuedBetween(new DateTimeImmutable('2026-11-01'), new DateTimeImmutable('2026-11-30'), ['q[kind_eq]' => 'vat'], limit: 50);

    expect($page['total'])->toBe(2)
        ->and($page['items'][0]->paidPrice)->toBe(12300)
        ->and($page['items'][0]->paidDate?->toDateString())->toBe('2026-11-03')
        ->and($page['items'][0]->isPaid())->toBeTrue();

    Http::assertSent(fn(Request $request): bool => str_contains(urldecode($request->url()), 'q[invoice_date_gteq]=2026-11-01&q[invoice_date_lteq]=2026-11-30&q[kind_eq]=vat&offset=0&limit=50'));
});

it('sends invoices to KSeF and reads the status, number and XML', function (): void {
    Http::fake([
        INFAKT . '/ksef2/documents/u1/send.json' => Http::response(['request_uuid' => 'r1', 'invoice_uuid' => 'u1', 'invoice_kind' => 'vat', 'ksef_number' => null, 'status' => 'pending', 'status_description' => null]),
        INFAKT . '/ksef2/documents/u1/status.json' => Http::response(['request_uuid' => 'r1', 'invoice_uuid' => 'u1', 'invoice_kind' => 'vat', 'ksef_number' => '5261040828-20261002-0A1B2C3D4E5F-6A', 'status' => 'success', 'status_description' => 'OK']),
        INFAKT . '/ksef2/documents/u1/download_xml.json' => Http::response('<Faktura/>', 200, ['Content-Type' => 'application/xml']),
        INFAKT . '/ksef2/integration.json' => Http::response(['active' => true, 'last_check_at' => null]),
        INFAKT . '/invoices/u1.json' => Http::response(['uuid' => 'u1', 'ksef_number' => null, 'ksef_data' => ['ksef_number' => 'K-1', 'status' => 'success']]),
    ]);

    $queued = Infakt::sendToKsef('u1');
    $status = Infakt::ksefStatus('u1');

    expect($queued->isPending())->toBeTrue()
        ->and($queued->requestUuid)->toBe('r1')
        ->and($status->isAccepted())->toBeTrue()
        ->and($status->isFailed())->toBeFalse()
        ->and($status->ksefNumber)->toBe('5261040828-20261002-0A1B2C3D4E5F-6A')
        ->and(Infakt::ksefXml('u1'))->toBe('<Faktura/>')
        ->and(Infakt::ksefConnected())->toBeTrue()
        ->and(Infakt::invoice('u1')->ksefNumber)->toBe('K-1')
        ->and(Infakt::invoice('u1')->isInKsef())->toBeTrue()
        ->and(KsefStatus::fromArray(['status' => 'error', 'status_description' => 'Błąd'])->isFailed())->toBeTrue();

    Http::assertSent(fn(Request $request): bool => $request->method() === 'POST' && str_ends_with($request->url(), '/ksef2/documents/u1/send.json'));
});
