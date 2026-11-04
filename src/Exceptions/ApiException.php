<?php

declare(strict_types=1);

namespace Beziworld\Infakt\Exceptions;

use Throwable;

/**
 * Raised when inFakt rejects a request, an asynchronous task fails, or the API cannot be reached.
 */
final class ApiException extends InfaktException
{
    /**
     * @param array<string, list<string>> $errors
     */
    public function __construct(
        string $message,
        private readonly ?int $httpStatus = null,
        private readonly array $errors = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $httpStatus ?? 0, $previous);
    }

    /**
     * @param array<array-key, mixed> $payload
     */
    public static function fromResponse(array $payload, int $httpStatus): self
    {
        $errors = self::fieldErrors($payload['errors'] ?? $payload['invoice_errors'] ?? null);
        $error = $payload['error'] ?? $payload['message'] ?? null;

        $description = match (true) {
            is_string($error) && $error !== '' => $error,
            $errors !== [] => self::describe($errors),
            default => sprintf('request failed with HTTP status %d', $httpStatus),
        };

        return new self('inFakt error: ' . $description, $httpStatus, $errors);
    }

    /**
     * @param array<array-key, mixed> $invoiceErrors
     */
    public static function taskFailed(array $invoiceErrors, ?string $description): self
    {
        $errors = self::fieldErrors($invoiceErrors);

        return new self('inFakt task failed: ' . ($errors !== [] ? self::describe($errors) : ($description ?? 'unknown error')), 422, $errors);
    }

    public static function taskTimeout(string $reference): self
    {
        return new self(sprintf('inFakt task %s is still being processed; check it later with task().', $reference));
    }

    public static function transport(Throwable $previous): self
    {
        return new self('Could not connect to inFakt: ' . $previous->getMessage(), previous: $previous);
    }

    public function httpStatus(): ?int
    {
        return $this->httpStatus;
    }

    /**
     * @return array<string, list<string>>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    public function isRateLimited(): bool
    {
        return in_array($this->httpStatus, [429, 503], true);
    }

    /**
     * @return array<string, list<string>>
     */
    private static function fieldErrors(mixed $errors): array
    {
        $result = [];

        foreach (is_array($errors) ? $errors : [] as $field => $messages) {
            $result[(string) $field] = array_values(array_filter(is_array($messages) ? $messages : [$messages], is_string(...)));
        }

        return $result;
    }

    /**
     * @param array<string, list<string>> $errors
     */
    private static function describe(array $errors): string
    {
        return implode('; ', array_map(static fn(string $field, array $messages): string => $field . ': ' . implode(', ', $messages), array_keys($errors), $errors));
    }
}
