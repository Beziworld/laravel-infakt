<?php

declare(strict_types=1);

namespace Beziworld\Infakt;

use Beziworld\Infakt\Exceptions\InvalidConfiguration;

/**
 * Validated, immutable view of the "infakt" configuration file.
 */
final readonly class InfaktConfig
{
    public const string PRODUCTION_URL = 'https://api.infakt.pl/api/v3';

    public const string SANDBOX_URL = 'https://api.sandbox-infakt.pl/api/v3';

    public function __construct(
        #[\SensitiveParameter]
        public string $apiKey,
        public bool $sandbox = false,
        public int $timeout = 30,
        public int $pollAttempts = 20,
        public int $pollIntervalMs = 500,
    ) {}

    /**
     * @param array<string, mixed> $config
     */
    public static function fromArray(array $config): self
    {
        $key = $config['api_key'] ?? null;
        /** @var array<string, mixed> $polling */
        $polling = is_array($config['polling'] ?? null) ? $config['polling'] : [];

        return new self(
            apiKey: is_string($key) && trim($key) !== '' ? trim($key) : throw InvalidConfiguration::missing('api_key', 'INFAKT_API_KEY'),
            sandbox: (bool) ($config['sandbox'] ?? false),
            timeout: is_numeric($config['timeout'] ?? null) && (int) $config['timeout'] > 0 ? (int) $config['timeout'] : 30,
            pollAttempts: is_numeric($polling['attempts'] ?? null) ? max(1, (int) $polling['attempts']) : 20,
            pollIntervalMs: is_numeric($polling['interval_ms'] ?? null) ? max(0, (int) $polling['interval_ms']) : 500,
        );
    }

    public function apiUrl(): string
    {
        return $this->sandbox ? self::SANDBOX_URL : self::PRODUCTION_URL;
    }
}
