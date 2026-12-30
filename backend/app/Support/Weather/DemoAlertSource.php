<?php

namespace App\Support\Weather;

/**
 * Labelled sample alerts (tracker-2-phase4-integrations, requirement 3.6): a warning and a watch for weather,
 * and flood notices, across at least two states. No network call. Each fetch keeps them current for a day.
 */
class DemoAlertSource implements AlertSource
{
    public function __construct(private readonly string $type) {}

    public function name(): string
    {
        return 'demo-'.$this->type;
    }

    public function demo(): bool
    {
        return true;
    }

    public function fetch(): array
    {
        $issued = now()->startOfHour()->subHour()->format('Y-m-d H:i:s');
        $expires = now()->startOfHour()->addDay()->format('Y-m-d H:i:s');
        $samples = $this->type === 'flood'
            ? [
                ['flood-1', 'warning', 'Demo flood notice: river level at warning level', 'Sample notice. Water level at a demo station on the Sungai Klang is above the warning level. Avoid low-lying roads.', ['Selangor', 'W.P. Kuala Lumpur']],
                ['flood-2', 'danger', 'Demo flood notice: river level at danger level', 'Sample notice. Water level at a demo station on the Sungai Kelantan is above the danger level. Follow instructions from local authorities.', ['Kelantan']],
            ]
            : [
                ['weather-1', 'warning', 'Demo warning: continuous heavy rain (second category)', 'Sample warning. Continuous heavy rain is expected in Selangor and Kuala Lumpur until tomorrow.', ['Selangor', 'W.P. Kuala Lumpur']],
                ['weather-2', 'watch', 'Demo advisory: thunderstorms in the afternoon', 'Sample advisory. Thunderstorms with heavy rain and strong winds are expected in Johor and Pulau Pinang.', ['Johor', 'Pulau Pinang']],
                ['weather-3', 'danger', 'Demo warning: dangerous continuous rain (third category)', 'Sample warning. Dangerous continuous rain is expected in Kelantan and Terengganu.', ['Kelantan', 'Terengganu']],
            ];

        return array_map(fn (array $s) => AlertNormaliser::item($s[0], $this->type, $s[1], $s[2], $s[3], $s[4], $issued, $expires, null), $samples);
    }
}
