<?php

declare(strict_types=1);

namespace Beziworld\Infakt\Events;

use Beziworld\Infakt\Data\WebhookEvent;

/**
 * Dispatched for every authentic webhook event, whatever its name.
 *
 * inFakt repeats undelivered events with the same uuid: listeners must be
 * idempotent and should skip uuids they have already processed.
 */
final readonly class WebhookReceived
{
    public function __construct(
        public WebhookEvent $event,
    ) {}
}
