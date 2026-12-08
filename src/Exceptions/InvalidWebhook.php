<?php

declare(strict_types=1);

namespace Beziworld\Infakt\Exceptions;

/**
 * Raised when a webhook request has an invalid signature or an unexpected body.
 */
final class InvalidWebhook extends InfaktException
{
    public static function invalidSignature(): self
    {
        return new self('inFakt webhook signature is invalid.');
    }

    public static function missingSecret(): self
    {
        return new self('inFakt webhook secret is not configured (INFAKT_WEBHOOK_SECRET).');
    }

    public static function malformed(): self
    {
        return new self('inFakt webhook body is malformed.');
    }
}
