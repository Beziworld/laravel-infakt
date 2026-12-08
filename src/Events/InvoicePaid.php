<?php

declare(strict_types=1);

namespace Beziworld\Infakt\Events;

use Beziworld\Infakt\Data\WebhookEvent;

/**
 * Dispatched when inFakt reports that an invoice was marked as paid ("invoice_paid").
 *
 * The resource may hold only the invoice uuid; read the current state from the API.
 */
final readonly class InvoicePaid
{
    public function __construct(
        public WebhookEvent $event,
    ) {}
}
