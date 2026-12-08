<?php

declare(strict_types=1);

namespace Beziworld\Geis\Console;

use Beziworld\Geis\Exceptions\GeisException;
use Beziworld\Geis\GeisManager;
use Illuminate\Console\Command;

/**
 * Read-only connection check: lists the packing types and the additional services enabled for the account.
 *
 * The command also serves as the "geis:ping" health check.
 */
final class CheckCommand extends Command
{
    /** @var string */
    protected $signature = 'geis:check
        {--connection= : Connection name from config/geis.php}
        {--country=PL : Destination country for the list of additional services}';

    /** @var array<string> */
    protected $aliases = ['geis:ping'];

    /** @var string */
    protected $description = 'Check the Geis GService credentials and list packing types and additional services';

    public function handle(GeisManager $geis): int
    {
        $connection = $this->option('connection');
        $country = $this->option('country');

        try {
            $client = $geis->connection(is_string($connection) && $connection !== '' ? $connection : null);
            $packingTypes = $client->packingTypes();
            $services = $client->services(is_string($country) && $country !== '' ? $country : 'PL');
        } catch (GeisException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf('Connected to %s as %s.', $client->config()->baseUrl(), $client->config()->customerCode));

        $this->table(['Packing type', 'Description', 'Returnable'], array_map(
            static fn($type): array => [$type->code, $type->description ?? '', $type->returnable ? 'yes' : 'no'],
            $packingTypes,
        ));

        $this->table(['Service', 'Code', 'Description'], array_map(
            static fn($service): array => [$service->abbreviation, $service->code ?? '', $service->description ?? ''],
            $services,
        ));

        return self::SUCCESS;
    }
}
