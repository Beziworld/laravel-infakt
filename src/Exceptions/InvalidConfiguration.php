<?php

declare(strict_types=1);

namespace Beziworld\Infakt\Exceptions;

/**
 * Raised when the package configuration is incomplete.
 */
final class InvalidConfiguration extends InfaktException
{
    public static function missing(string $key, string $env): self
    {
        return new self(sprintf('inFakt "%s" is not configured. Set %s in the environment.', $key, $env));
    }
}
