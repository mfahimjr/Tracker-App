<?php

namespace App\Console\Commands;

use App\Support\ExchangeRates;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('rates:sync')]
#[Description('Fetch exchange rates from Bank Negara Malaysia, or store labelled demo rates')]
class SyncExchangeRates extends Command
{
    public function handle(ExchangeRates $rates): int
    {
        $result = $rates->sync();
        if ($result['error']) {
            $this->warn($result['error'].' Demo rates were stored instead.');
        }
        $this->info("Stored {$result['stored']} rate(s) from {$result['source']}.");

        return self::SUCCESS;
    }
}
