<?php

declare(strict_types=1);

namespace Beziworld\Infakt\Events;

use Beziworld\Infakt\Data\WebhookEvent;

/**
 * Dispatched when KSeF accepted an invoice ("send_to_ksef_success").
 *
 * The KSeF number is available in $event->event->ksefStatus()?->ksefNumber.
 */
final readonly class KsefInvoiceAccepted
{
    public function __construct(
        public WebhookEvent $event,
    ) {}
}
