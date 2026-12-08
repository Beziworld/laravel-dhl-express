<?php

declare(strict_types=1);

namespace Beziworld\DhlExpress\Console;

use Beziworld\DhlExpress\DhlExpressManager;
use Beziworld\DhlExpress\Exceptions\DhlExpressException;
use Illuminate\Console\Command;

/**
 * Verifies the credentials of one or every configured connection with a read-only address validation call.
 *
 * The command also serves as the "dhl-express:ping" health check.
 */
final class CheckCommand extends Command
{
    /** @var string */
    protected $signature = 'dhl-express:check {connection? : Connection name; every connection when omitted}';

    /** @var array<string> */
    protected $aliases = ['dhl-express:ping'];

    /** @var string */
    protected $description = 'Check the MyDHL API credentials with a read-only address validation call';

    public function handle(DhlExpressManager $manager): int
    {
        $argument = $this->argument('connection');
        $names = is_string($argument) && $argument !== '' ? [$argument] : $manager->connectionNames();
        $failed = false;

        foreach ($names as $name) {
            try {
                $client = $manager->connection($name);
                $shipper = $client->config()->requireShipper();
                $matches = $client->validateAddress($shipper->countryCode, $shipper->postalCode, $shipper->city, 'pickup');
                $this->components->info(sprintf('%s: credentials accepted by %s (%d matching localities).', $name, $client->config()->baseUrl(), count($matches)));
            } catch (DhlExpressException $exception) {
                $failed = true;
                $this->components->error(sprintf('%s: %s', $name, $exception->getMessage()));
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
