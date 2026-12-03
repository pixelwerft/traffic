<?php

namespace pixelwerft\traffic\sources;

/**
 * A source of analytics reports. Google Analytics 4 is the first; others (Plausible, Matomo, Fathom, Umami) can
 * implement the same interface later.
 *
 * Reports are normalised: a list of rows, each with the requested dimensions and metrics by name. A source that cannot
 * answer (not configured, unreachable) returns null instead of throwing, so a page or widget can show a note and go on.
 */
interface SourceInterface
{
    public function name(): string;

    /**
     * Whether the source is set up for a site.
     */
    public function isConfigured(int $siteId): bool;

    /**
     * @param string[] $metrics
     * @param string[] $dimensions
     * @param array{dimension:string,match:string,value:string}[] $filters `match`: exact, contains, regex, begins
     * @param array{field:string,desc:bool}|null $orderBy
     * @return array<int,array<string,string|int|float>>|null
     */
    public function report(int $siteId, array $metrics, array $dimensions, string $from, string $to, array $filters = [], ?array $orderBy = null, int $limit = 100): ?array;

    /**
     * Realtime report (the last 30 minutes).
     *
     * @return array<int,array<string,string|int|float>>|null
     */
    public function realtime(int $siteId, array $metrics, array $dimensions, int $limit = 20): ?array;

    /**
     * Checks the connection for a site and says what is wrong, step by step.
     *
     * @return array<int,array{label:string,ok:bool,message:string}>
     */
    public function diagnose(int $siteId): array;
}
