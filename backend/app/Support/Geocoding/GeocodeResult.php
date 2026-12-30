<?php

namespace App\Support\Geocoding;

use App\Support\MalaysianStates;

/** A formatted address with state, district and country (tracker-2-phase4-integrations, glossary). */
final class GeocodeResult
{
    public function __construct(
        public readonly string $address,
        public readonly ?string $state,
        public readonly ?string $district,
        public readonly ?string $country,
        public readonly string $source,
        public readonly ?float $lat = null,
        public readonly ?float $lng = null,
    ) {}

    /** Provider text trimmed and bounded; the state is stored as one of the Malaysian names, or null. */
    public static function make(string $address, ?string $state, ?string $district, ?string $country, string $source, ?float $lat = null, ?float $lng = null): self
    {
        $clean = fn (?string $s, int $max) => $s === null || trim($s) === '' ? null : mb_substr(trim(strip_tags($s)), 0, $max);

        return new self((string) $clean($address, 300), MalaysianStates::normalise($state), $clean($district, 80), $clean($country, 80), $source, $lat, $lng);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['address' => $this->address, 'state' => $this->state, 'district' => $this->district, 'country' => $this->country,
            'source' => $this->source, 'latitude' => $this->lat, 'longitude' => $this->lng];
    }

    /** @param  array<string, mixed>  $a */
    public static function fromArray(array $a): self
    {
        return new self($a['address'], $a['state'], $a['district'], $a['country'], $a['source'], $a['latitude'] ?? null, $a['longitude'] ?? null);
    }
}
