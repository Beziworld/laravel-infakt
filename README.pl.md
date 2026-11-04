# Laravel inFakt

Klient API v3 [inFakt](https://www.infakt.pl) dla Laravela: faktury (tworzone przez asynchroniczne zadania,
opcjonalnie z wysyłką do KSeF), PDF, płatności, wysyłka e-mail i kontrahenci.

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
```

## Autor

Pakiet tworzy i rozwija **Kamil Ćwiertnia**, [beziworld.eu](https://beziworld.eu), [biuro@beziworld.eu](mailto:biuro@beziworld.eu).
Potrzebujesz integracji fakturowania lub KSeF? Zapraszam do kontaktu przez [beziworld.eu](https://beziworld.eu).

## Licencja

MIT. Pakiet nie jest powiązany z inFakt.
