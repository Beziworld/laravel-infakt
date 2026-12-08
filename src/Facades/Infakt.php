<?php

declare(strict_types=1);

namespace Beziworld\Infakt\Facades;

use Beziworld\Infakt\InfaktClient;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \Beziworld\Infakt\Data\Invoice createInvoice(\Beziworld\Infakt\Data\InvoiceRequest $request, bool $sendToKsef = false)
 * @method static \Beziworld\Infakt\Data\Task createInvoiceAsync(\Beziworld\Infakt\Data\InvoiceRequest $request, bool $sendToKsef = false)
 * @method static \Beziworld\Infakt\Data\Invoice createProforma(\Beziworld\Infakt\Data\InvoiceRequest $request)
 * @method static \Beziworld\Infakt\Data\Invoice createCorrection(\Beziworld\Infakt\Data\CorrectionRequest $request, bool $sendToKsef = false)
 * @method static \Beziworld\Infakt\Data\Invoice correction(string $uuid)
 * @method static array{items: list<\Beziworld\Infakt\Data\Invoice>, total: int} corrections(array<string, scalar> $filters = [], int $offset = 0, int $limit = 25)
 * @method static string correctionPdf(string $uuid, string $documentType = 'original', string $locale = 'pl')
 * @method static \Beziworld\Infakt\Data\Task task(string $reference)
 * @method static \Beziworld\Infakt\Data\Invoice invoice(string $uuid)
 * @method static array{items: list<\Beziworld\Infakt\Data\Invoice>, total: int} invoices(array<string, scalar> $filters = [], int $offset = 0, int $limit = 25)
 * @method static array{items: list<\Beziworld\Infakt\Data\Invoice>, total: int} invoicesIssuedBetween(\DateTimeInterface $from, \DateTimeInterface $to, array<string, scalar> $filters = [], int $offset = 0, int $limit = 25)
 * @method static void deleteInvoice(string $uuid)
 * @method static string pdf(string $uuid, string $documentType = 'original', string $locale = 'pl')
 * @method static \Beziworld\Infakt\Data\Task markAsPaid(string $uuid, ?\DateTimeInterface $paidDate = null)
 * @method static void sendByEmail(string $uuid, ?string $recipient = null, string $printType = 'original', string $locale = 'pl', bool $sendCopy = false)
 * @method static list<array<array-key, mixed>> clients(array<string, scalar> $filters = [], int $offset = 0, int $limit = 25)
 * @method static array<array-key, mixed> createClient(array<string, mixed> $client)
 * @method static \Beziworld\Infakt\Data\KsefStatus sendToKsef(string $uuid)
 * @method static \Beziworld\Infakt\Data\KsefStatus ksefStatus(string $uuid)
 * @method static string ksefXml(string $uuid)
 * @method static bool ksefConnected()
 * @method static \Beziworld\Infakt\InfaktConfig config()
 *
 * @see InfaktClient
 */
final class Infakt extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return InfaktClient::class;
    }
}
