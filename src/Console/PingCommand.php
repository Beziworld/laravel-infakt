<?php

declare(strict_types=1);

namespace Beziworld\Infakt\Console;

use Beziworld\Infakt\Exceptions\InfaktException;
use Beziworld\Infakt\InfaktClient;
use Illuminate\Console\Command;

/**
 * Verifies the API key with a read-only request for a single invoice of the list.
 */
final class PingCommand extends Command
{
    /** @var string */
    protected $signature = 'infakt:ping';

    /** @var string */
    protected $description = 'Check the inFakt API key and connection with a read-only request';

    public function handle(): int
    {
        try {
            $client = $this->laravel->make(InfaktClient::class);
            $page = $client->invoices(limit: 1);
        } catch (InfaktException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info(sprintf(
            'Connected to inFakt (%s): %d invoices on the account.',
            $client->config()->sandbox ? 'sandbox' : 'production',
            $page['total'],
        ));

        return self::SUCCESS;
    }
}
