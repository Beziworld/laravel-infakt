<?php

declare(strict_types=1);

namespace Beziworld\Infakt\Http\Controllers;

use Beziworld\Infakt\Data\WebhookEvent;
use Beziworld\Infakt\Events\InvoicePaid;
use Beziworld\Infakt\Events\KsefInvoiceAccepted;
use Beziworld\Infakt\Events\KsefInvoiceRejected;
use Beziworld\Infakt\Events\WebhookReceived;
use Beziworld\Infakt\Exceptions\InvalidWebhook;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use JsonException;
use Psr\Log\LoggerInterface;

/**
 * Receives inFakt webhook events.
 *
 * The address verification request carries only a "verification_code", which
 * is echoed back; it is sent before the webhook secret exists, so it is not
 * signed. Every other request must carry the X-Infakt-Signature header, the
 * hexadecimal HMAC-SHA256 of the raw body computed with the webhook secret.
 * Authentic events are acknowledged with HTTP 200; rejected ones with HTTP 401
 * or 400, which makes inFakt retry the delivery.
 */
final class WebhookController
{
    public function __construct(
        private readonly Config $config,
        private readonly Dispatcher $events,
        private readonly LoggerInterface $logger,
    ) {}

    public function __invoke(Request $request): Response|JsonResponse
    {
        $body = $request->getContent();

        try {
            $payload = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $payload = null;
        }

        if (is_array($payload) && ! isset($payload['event']) && is_string($payload['verification_code'] ?? null)) {
            return new JsonResponse(['verification_code' => $payload['verification_code']]);
        }

        try {
            $secret = $this->config->get('infakt.webhooks.secret');

            if (! is_string($secret) || trim($secret) === '') {
                throw InvalidWebhook::missingSecret();
            }

            $signature = strtolower(trim((string) $request->headers->get('X-Infakt-Signature', '')));

            if ($signature === '' || ! hash_equals(hash_hmac('sha256', $body, trim($secret)), $signature)) {
                throw InvalidWebhook::invalidSignature();
            }
        } catch (InvalidWebhook $exception) {
            return $this->reject($request, $exception, 401);
        }

        if (! is_array($payload) || ! is_array($payload['event'] ?? null)) {
            return $this->reject($request, InvalidWebhook::malformed(), 400);
        }

        $event = WebhookEvent::fromArray($payload);

        $this->events->dispatch(new WebhookReceived($event));

        $specific = match ($event->name) {
            'invoice_paid' => new InvoicePaid($event),
            'send_to_ksef_success' => new KsefInvoiceAccepted($event),
            'send_to_ksef_error' => new KsefInvoiceRejected($event),
            default => null,
        };

        if ($specific !== null) {
            $this->events->dispatch($specific);
        }

        return new Response('', 200);
    }

    private function reject(Request $request, InvalidWebhook $exception, int $status): Response
    {
        $this->logger->warning('Rejected inFakt webhook: ' . $exception->getMessage(), ['ip' => $request->ip()]);

        return new Response('', $status);
    }
}
