<?php

namespace pixelwerft\traffic\helpers;

use Craft;

/**
 * Static page caches (Blitz, Cache Booster) answer a page without Craft, so the plugin never sees those requests.
 * This keeps bot answers out of them, and builds the patterns that send bots and visits from AI services to Craft.
 */
class StaticCache
{
    public const BLITZ = 'putyourlightson\\blitz\\Blitz';
    public const BLITZ_REQUEST = 'putyourlightson\\blitz\\services\\CacheRequestService';
    public const CACHE_BOOSTER = 'pixelwerft\\cachebooster\\CacheBooster';

    /**
     * Tells every static cache that is installed not to keep the current response.
     */
    public static function skip(): void
    {
        $plugins = Craft::$app->getPlugins();
        // getPlugin() is null for a plugin that is installed but disabled
        try {
            $blitz = $plugins->getPlugin('blitz');
            if ($blitz !== null && is_a($blitz, self::BLITZ)) {
                $blitz->generateCache->options->cachingEnabled = false;
            }
        } catch (\Throwable $e) {
            Craft::warning('Could not switch off Blitz for a bot answer: ' . $e->getMessage(), __METHOD__);
        }
        // Cache Booster writes every 200 HTML page of a guest and does not look at Cache-Control
        try {
            $booster = $plugins->getPlugin('cache-booster');
            if ($booster !== null && is_a($booster, self::CACHE_BOOSTER)) {
                $booster->pages->skipCurrentRequest();
            }
        } catch (\Throwable $e) {
            Craft::warning('Could not switch off Cache Booster for a bot answer: ' . $e->getMessage(), __METHOD__);
        }
    }

    /**
     * @return string[] names of the static caches installed and enabled
     */
    public static function installed(): array
    {
        $plugins = Craft::$app->getPlugins();
        return array_values(array_filter([
            $plugins->isPluginEnabled('blitz') ? 'Blitz' : null,
            $plugins->isPluginEnabled('cache-booster') ? 'Cache Booster' : null,
        ]));
    }

    /**
     * The user agents of all bots the plugin knows, as one case-insensitive regular expression.
     */
    public static function userAgentPattern(): string
    {
        $tokens = [];
        foreach (Bots::LIST as $token => $bot) {
            if (empty($bot['robotsOnly'])) {
                $tokens[] = self::quote($token);
            }
        }
        return '(' . implode('|', $tokens) . ')';
    }

    /**
     * The hosts of the AI services, as found in the Referer header.
     */
    public static function referrerPattern(): string
    {
        return '//([^/]+\.)?(' . implode('|', array_map([self::class, 'quote'], array_keys(Referrals::HOSTS))) . ')(/|:|$)';
    }

    /**
     * utm_source with the host of an AI service (ChatGPT adds utm_source=chatgpt.com to its links).
     */
    public static function queryPattern(): string
    {
        return '(^|&)utm_source=(' . implode('|', array_map([self::class, 'quote'], array_keys(Referrals::HOSTS))) . ')';
    }

    /**
     * The snippets for the static caches: Cache Booster settings, and conditions for Blitz's server rewrite.
     *
     * @return array{cacheBooster:string,apache:string,nginx:string}
     */
    public static function snippets(bool $referrals): array
    {
        $ua = self::userAgentPattern();
        $ref = self::referrerPattern();
        $query = self::queryPattern();

        $cacheBooster = "// config/cache-booster.php – then run `php craft cache-booster/cache/rules` and update the server rules\n"
            . "'bypassUserAgents' => ['" . addcslashes($ua, "'\\") . "'],\n";
        if ($referrals) {
            $cacheBooster .= "'bypassReferrers' => ['" . addcslashes($ref, "'\\") . "'],\n"
                . "'bypassQueryStrings' => ['" . addcslashes($query, "'\\") . "'],\n";
        }

        $apache = "# Traffic: bots" . ($referrals ? ' and visits from AI services' : '') . " get the page from Craft\n"
            . "# (add to the conditions in front of Blitz's RewriteRule)\n"
            . "RewriteCond %{HTTP_USER_AGENT} !$ua [NC]\n";
        if ($referrals) {
            $apache .= "RewriteCond %{HTTP_REFERER} !$ref [NC]\n"
                . "RewriteCond %{QUERY_STRING} !$query [NC]\n";
        }

        $nginx = "# Traffic: bots" . ($referrals ? ' and visits from AI services' : '') . " get the page from Craft\n"
            . "# (in the http block; then skip Blitz's file while \$traffic_bypass is 1)\n"
            . "map \$http_user_agent \$traffic_bypass_ua {\n    default 0;\n    \"~*$ua\" 1;\n}\n";
        if ($referrals) {
            $nginx .= "map \$http_referer \$traffic_bypass_ref {\n    default 0;\n    \"~*$ref\" 1;\n}\n"
                . "map \$args \$traffic_bypass_query {\n    default 0;\n    \"~*$query\" 1;\n}\n"
                . "map \"\$traffic_bypass_ua\$traffic_bypass_ref\$traffic_bypass_query\" \$traffic_bypass {\n    default 1;\n    000 0;\n}\n";
        } else {
            $nginx .= "map \$traffic_bypass_ua \$traffic_bypass {\n    default \$traffic_bypass_ua;\n}\n";
        }

        return ['cacheBooster' => $cacheBooster, 'apache' => $apache, 'nginx' => $nginx];
    }

    private static function quote(string $value): string
    {
        return str_replace('\\-', '-', preg_quote($value));
    }
}
