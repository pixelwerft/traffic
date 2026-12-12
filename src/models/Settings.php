<?php

namespace pixelwerft\traffic\models;

use craft\base\Model;

/**
 * Plugin settings. They live in the project config, so on a live server (`allowAdminChanges` off) they change with a
 * deploy. What has to change on production – the AI rules and the robots.txt of a site – is kept in the database.
 */
class Settings extends Model
{
    /**
     * @var bool Show «Traffic» in the control panel navigation. Off by default: the pages are reachable from the
     * dashboard widgets. When on, user groups with the permission «View traffic data» see the item.
     */
    public bool $showInNav = false;

    /**
     * @var bool Count requests of AI crawlers, AI search bots and live fetches (daily counters, no IP addresses).
     */
    public bool $aiWatch = true;

    /**
     * @var bool Count visits referred by AI services (Referer header or `utm_source`).
     */
    public bool $aiReferrals = true;

    /**
     * @var bool Log each request of a bot or scraper tool (time, IP address, page, answer, user agent) to
     * storage/logs/traffic-bots-<date>.log. Off by default: IP addresses are personal data.
     */
    public bool $requestLog = false;

    /**
     * @var int Days the request log is kept.
     */
    public int $requestLogDays = 30;

    /**
     * @var bool Blitz serves its cached pages through PHP before the plugin sees the request. On: bots and visits from
     * AI services skip Blitz's cache, so they are counted and the AI rules apply. Pages Blitz's web server rewrite
     * or Cache Booster answer need the bypass conditions in the server rules (see the settings).
     */
    public bool $staticCacheBypass = true;

    /**
     * @var bool Apply the AI rules: robots.txt and 403 for blocked bots. The rules themselves are kept per site in
     * the database and are all off until someone switches them on.
     */
    public bool $aiControl = true;

    /**
     * @var string Path or environment variable pointing to the JSON key file of the Google service account.
     */
    public string $ga4Credentials = '$TRAFFIC_GA4_CREDENTIALS';

    /**
     * @var array<string,string> GA4 property ID per site handle. Values may be environment variables.
     */
    public array $ga4PropertyIds = [];

    /**
     * @var int Seconds a GA4 report is cached.
     */
    public int $cacheDuration = 3600;

    /**
     * @var string[] Where the page performance block shows in the sidebar of the edit screen: `*` for every element
     * with a public URL, otherwise `section:<uid>` and `group:<uid>` (category groups). Empty: nowhere.
     */
    public array $sidebarSources = ['*'];

    /**
     * @var string Colours of charts and bars: `blue`, `ocean`, `forest`, `sunset` or `mono`.
     */
    public string $colourScheme = 'blue';

    /**
     * @var bool Tighter rows in the widgets.
     */
    public bool $compact = false;

    /**
     * @var bool Thin bars in the ranked lists.
     */
    public bool $slimBars = false;

    /**
     * The «everywhere» checkbox posts `*` as a string, nothing ticked posts an empty string.
     */
    public function setAttributes($values, $safeOnly = true): void
    {
        if (is_array($values) && array_key_exists('sidebarSources', $values)) {
            $v = $values['sidebarSources'];
            $values['sidebarSources'] = $v === '*' ? ['*'] : array_values(array_filter((array)$v));
        }
        parent::setAttributes($values, $safeOnly);
    }

    protected function defineRules(): array
    {
        return [
            [['showInNav', 'aiWatch', 'aiReferrals', 'aiControl', 'requestLog', 'staticCacheBypass', 'compact', 'slimBars'], 'boolean'],
            [['requestLogDays'], 'integer', 'min' => 1, 'max' => 365],
            [['colourScheme'], 'in', 'range' => ['blue', 'ocean', 'forest', 'sunset', 'mono']],
            [['cacheDuration'], 'integer', 'min' => 0],
            [['ga4Credentials'], 'string'],
            [['ga4PropertyIds', 'sidebarSources'], 'safe'],
        ];
    }
}
