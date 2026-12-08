# Laravel inFakt

Klient API v3 [inFakt](https://www.infakt.pl) dla Laravela: faktury (tworzone przez asynchroniczne zadania,
opcjonalnie z wysyłką do KSeF), proformy i korekty, status, numer i XML KSeF, podpisane webhooki, PDF, płatności,
wysyłka e-mail i kontrahenci.

[English documentation](README.md)

## Instalacja

```bash
composer require beziworld/laravel-infakt
```

```dotenv
INFAKT_API_KEY=klucz-api
INFAKT_SANDBOX=false
```

## Wystawienie faktury

```php
use Beziworld\Infakt\Data\InvoiceRequest;
use Beziworld\Infakt\Data\Service;
use Beziworld\Infakt\Facades\Infakt;

$faktura = Infakt::createInvoice(new InvoiceRequest(
    services: [new Service('Wykonanie strony', unitNetPrice: 500000)],   // kwoty w groszach
    clientCompanyName: 'ACME Sp. z o.o.',
    clientTaxCode: '5261040828',
    clientCity: 'Warszawa',
    clientPostCode: '00-001',
    paymentDate: now()->addDays(14),
), sendToKsef: true);

Infakt::sendByEmail($faktura->uuid);
```

`createInvoice()` czeka, aż inFakt przetworzy zadanie. W jobach użyj `createInvoiceAsync()` i `task()`.

## Pozostałe operacje

```php
Infakt::pdf($uuid);
Infakt::markAsPaid($uuid, now());
Infakt::invoices(['q[invoice_date_gteq]' => '2026-11-01']);
Infakt::invoicesIssuedBetween(now()->startOfMonth(), now(), ['q[paid_date_null]' => true]);   // nieopłacone
$faktura->paidPrice; $faktura->leftToPay; $faktura->paidDate;                        // stan płatności
```

## Proformy i korekty

```php
use Beziworld\Infakt\Data\CorrectionRequest;

$proforma = Infakt::createProforma($zadanie);    // rodzaj "proforma", nie trafia do KSeF

$korekta = Infakt::createCorrection(new CorrectionRequest(
    correctedInvoiceNumber: '1/10/2026',
    lines: [[
        new Service('Usługa', unitNetPrice: 10000),   // pozycja przed korektą
        new Service('Usługa', unitNetPrice: 8000),    // pozycja po korekcie
    ]],
    reason: 'other',                                  // "mistake" (pomyłka) albo "other" (zwrot, rabat)
    correctedInvoiceUuid: $faktura->uuid,
), sendToKsef: true);
```

API inFakt nie ma operacji zamiany proformy na fakturę VAT; fakturę wystawia się przez `createInvoice()`.

## KSeF

```php
Infakt::sendToKsef($uuid);            // wysyłka istniejącej faktury lub korekty, status "pending"
Infakt::ksefStatus($uuid);            // pending, sent, success, error, cancelled; ksefNumber, description
Infakt::ksefXml($uuid);               // XML FA zapisany w KSeF
Infakt::ksefConnected();              // czy konto jest połączone z KSeF
```

Połączenie z KSeF konfiguruje się certyfikatem w aplikacji inFakt. API inFakt nie udostępnia UPO.

## Webhooki

Adres `https://twoja-aplikacja.pl/infakt/webhook` dodaje się w aplikacji inFakt (Ustawienia → Inne opcje →
Webhooki) i weryfikuje przyciskiem **Weryfikuj**; trasa odsyła kod weryfikacyjny. Wygenerowany sekret zapisz w `.env`:

```dotenv
INFAKT_WEBHOOKS_ENABLED=true
INFAKT_WEBHOOK_SECRET=sekret-z-infakt
```

Każde zdarzenie jest sprawdzane podpisem HMAC-SHA256 z nagłówka `X-Infakt-Signature`. Prawdziwe zdarzenia
wywołują `WebhookReceived` oraz, zależnie od nazwy, `InvoicePaid`, `KsefInvoiceAccepted` lub `KsefInvoiceRejected`.
inFakt ponawia niedostarczone zdarzenia z tym samym `uuid`, więc listenery muszą być idempotentne.

## Testy w aplikacji

`Infakt::fake()` podmienia odpowiedzi inFakt na przygotowane, więc w testach działa prawdziwy klient, odpytywanie
zadań i obiekty danych, bez połączenia z siecią. Asercje widzą tylko zapytania wysłane do inFakt.

```php
use Beziworld\Infakt\Facades\Infakt;

Infakt::fake();                                                        // faktura, zadanie zakończone, KSeF przyjął, PDF, XML
Infakt::fake(['ksef2/documents/*/status.json' => ['status' => 'error', 'status_description' => 'Odrzucona']]);

Infakt::assertInvoiceCreated(fn (array $faktura) => $faktura['client_tax_code'] === '5261040828');
Infakt::assertCorrectionCreated();
Infakt::assertSentToKsef($uuid);
Infakt::assertSentCount(3);
Infakt::assertNothingSent();
```

## Niezawodność i diagnostyka

- **Ponawianie:** błędy połączenia, HTTP 429 i 5xx są ponawiane z rosnącym opóźnieniem tylko dla zapytań
  odczytujących (dokumenty, listy, PDF i XML, status zadań i KSeF) (`INFAKT_RETRY_ATTEMPTS=3`,
  `INFAKT_RETRY_SLEEP=200` ms, `1` wyłącza). Tworzenie dokumentów, wysyłka e-mail, oznaczanie płatności i wysyłka
  do KSeF nigdy nie są ponawiane: API nie ma klucza idempotencji, więc ponowienie mogłoby je zdublować.
- **Logi:** `INFAKT_LOG_CHANNEL` wskazuje kanał logów, do którego trafia metoda, URL, status i czas każdego
  zapytania. Treść, nagłówki i klucz API nigdy nie są logowane.
- **Sprawdzenie połączenia:** `php artisan infakt:ping` weryfikuje klucz API zapytaniem tylko do odczytu.
- **About:** `php artisan about` pokazuje środowisko, obecność klucza API i sekretu webhooków, trasę webhooków
  i kanał logów.

## Autor

Pakiet tworzy i rozwija **Kamil Ćwiertnia**, [beziworld.eu](https://beziworld.eu), [biuro@beziworld.eu](mailto:biuro@beziworld.eu).
Potrzebujesz integracji fakturowania lub KSeF? Zapraszam do kontaktu przez [beziworld.eu](https://beziworld.eu).

## Licencja

MIT. Pakiet nie jest powiązany z inFakt.
