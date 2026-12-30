<?php

namespace App\Support\Weather;

/**
 * A feed of weather or flood alerts. Items come back already normalised by AlertNormaliser.
 *
 * @phpstan-type AlertItem array{external_id: string, type: string, severity: string, title: string, body: ?string, areas: list<string>, issued_at: ?string, expires_at: ?string, source_url: ?string}
 */
interface AlertSource
{
    /** Stored as alerts.source, such as "demo-weather" or "met-datagovmy". */
    public function name(): string;

    public function demo(): bool;

    /**
     * @return list<array<string, mixed>>
     *
     * @throws AlertFetchFailed
     */
    public function fetch(): array;
}
