<?php

declare(strict_types=1);

namespace Beziworld\Infakt\Events;

use Beziworld\Infakt\Data\WebhookEvent;

/**
 * Dispatched when KSeF rejected an invoice or its submission failed ("send_to_ksef_error").
 *
 * The reason is available in $event->event->ksefStatus()?->description.
 */
final readonly class KsefInvoiceRejected
{
    public function __construct(
        public WebhookEvent $event,
    ) {}
}
