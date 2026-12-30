<?php

namespace App\Console\Commands;

use App\Support\Weather\WeatherService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('alerts:fetch {type=all : weather, flood or all}')]
#[Description('Fetch weather warnings and flood notices, store them and notify the people in affected states')]
class FetchAlerts extends Command
{
    /** tracker-2-phase4-integrations, requirement 3.2. A failed feed keeps its stored alerts. */
    public function handle(WeatherService $weather): int
    {
        $types = $this->argument('type') === 'all' ? ['weather', 'flood'] : [(string) $this->argument('type')];
        foreach ($types as $type) {
            if (! in_array($type, ['weather', 'flood'], true)) {
                $this->error('Type must be weather, flood or all.');

                return self::INVALID;
            }
            $result = $weather->fetch($type);
            $mode = $weather->status($type)['mode'];
            $result['ok']
                ? $this->info("{$type} ({$mode}): {$result['created']} new, {$result['updated']} updated, {$result['expired']} expired.")
                : $this->warn("{$type} ({$mode}): fetch failed, stored alerts kept. {$result['error']}");
        }

        return self::SUCCESS;
    }
}
