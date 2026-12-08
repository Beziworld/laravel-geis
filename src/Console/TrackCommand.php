<?php

declare(strict_types=1);

namespace Beziworld\Geis\Console;

use Beziworld\Geis\Exceptions\GeisException;
use Beziworld\Geis\Tracking\TrackingPoller;
use Illuminate\Console\Command;

/**
 * Tracks Geis shipments and dispatches ShipmentStatusChanged for every status change.
 */
final class TrackCommand extends Command
{
    /** @var string */
    protected $signature = 'geis:track
        {numbers?* : Shipment numbers; the numbers returned by the configured resolver when omitted}
        {--connection= : Configured connection; the default one when omitted}';

    /** @var string */
    protected $description = 'Detect Geis shipment status changes and dispatch ShipmentStatusChanged events';

    public function handle(TrackingPoller $poller): int
    {
        $numbers = $this->argument('numbers');
        $numbers = is_array($numbers) && $numbers !== [] ? $numbers : null;
        $connection = $this->option('connection');

        try {
            $result = $poller->poll($numbers, is_string($connection) && $connection !== '' ? $connection : null);
        } catch (GeisException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        foreach ($result->failures as $number => $message) {
            $this->components->error(sprintf('%s: %s', $number, $message));
        }

        $this->components->info(sprintf(
            'Geis: %d shipment(s) checked, %d status change(s) dispatched, %d failed.',
            $result->checked,
            count($result->changed),
            count($result->failures),
        ));

        return $result->failed() ? self::FAILURE : self::SUCCESS;
    }
}
