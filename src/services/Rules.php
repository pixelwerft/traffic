<?php

namespace pixelwerft\traffic\services;

use Craft;
use craft\db\Query;
use craft\helpers\Db;
use pixelwerft\traffic\helpers\Bots;
use pixelwerft\traffic\helpers\ServerRules;
use pixelwerft\traffic\migrations\Install;
use yii\base\Component;

/**
 * The AI rules of a site and the robots.txt built from them.
 *
 * A rule has two switches: `robots` (disallow in robots.txt) and `block` (answer with 403). They are set per category,
 * and a bot can follow its category (null) or override it. Everything is off until someone switches it on.
 *
 * The rules are kept in the database, not in the project config, so they can be changed on a live server.
 */
class Rules extends Component
{
    private const CACHE_ROBOTS_SITES = 'traffic:robots-sites';

    /** @var array<int,array<string,array{robots:?bool,block:?bool}>> */
    private array $memo = [];

    /**
     * @return array<string,array{robots:?bool,block:?bool}> keyed by `category:<name>` and `bot:<token>`
     */
    public function forSite(int $siteId): array
    {
        if (!isset($this->memo[$siteId])) {
            $rules = [];
            foreach ((new Query())->from(Install::RULES)->where(['siteId' => $siteId])->all() as $row) {
                $rules[$row['ruleKey']] = [
                    'robots' => $row['robots'] === null ? null : (bool)$row['robots'],
                    'block' => $row['block'] === null ? null : (bool)$row['block'],
                ];
            }
            $this->memo[$siteId] = $rules;
        }
        return $this->memo[$siteId];
    }

    /**
     * What applies to a bot on a site: its own setting where it has one, otherwise the one of its category.
     *
     * @return array{robots:bool,block:bool}
     */
    public function effective(int $siteId, string $bot): array
    {
        $rules = $this->forSite($siteId);
        $category = Bots::category($bot);
        $own = $rules["bot:$bot"] ?? ['robots' => null, 'block' => null];
        $cat = $rules["category:$category"] ?? ['robots' => null, 'block' => null];
        return [
            'robots' => $own['robots'] ?? $cat['robots'] ?? false,
            'block' => $own['block'] ?? $cat['block'] ?? false,
        ];
    }

    /**
     * @param array<string,array{robots:?bool,block:?bool}> $rules
     */
    public function save(int $siteId, array $rules): void
    {
        $db = Craft::$app->getDb();
        $transaction = $db->beginTransaction();
        try {
            Db::delete(Install::RULES, ['siteId' => $siteId]);
            foreach ($rules as $key => $rule) {
                if ($rule['robots'] === null && $rule['block'] === null) {
                    continue;
                }
                Db::insert(Install::RULES, [
                    'siteId' => $siteId,
                    'ruleKey' => $key,
                    'robots' => $rule['robots'],
                    'block' => $rule['block'],
                ]);
            }
            $transaction->commit();
        } catch (\Throwable $e) {
            $transaction->rollBack();
            throw $e;
        }
        unset($this->memo[$siteId]);
    }

    /**
     * Bots that get a 403 on a site. `robotsOnly` tokens never appear in a user agent, so they are left out.
     *
     * @return string[]
     */
    public function blockedTokens(int $siteId): array
    {
        $tokens = [];
        foreach (Bots::LIST as $token => $bot) {
            if (empty($bot['robotsOnly']) && $this->effective($siteId, $token)['block']) {
                $tokens[] = $token;
            }
        }
        return $tokens;
    }

    /**
     * The 403 rules of a site as Apache, Nginx and Cloudflare configuration.
     *
     * When several sites share a server, the Apache and Cloudflare rules are limited to the host of the site. Sites
     * on the same host (e.g. /de/) cannot be told apart that way; then the rule covers all of them.
     *
     * @return array{snippets:array<string,string>,sharedHost:bool}
     */
    public function serverRules(int $siteId): array
    {
        $sites = Craft::$app->getSites();
        $site = $sites->getSiteById($siteId);
        $host = $site ? $this->host($site) : null;

        $sharedHost = false;
        $hostFilter = null;
        if ($host && count($sites->getAllSites()) > 1) {
            foreach ($sites->getAllSites() as $other) {
                if ($other->id !== $siteId && $this->host($other) === $host) {
                    $sharedHost = true;
                    break;
                }
            }
            $hostFilter = $sharedHost ? null : $host;
        }

        $tokens = $this->blockedTokens($siteId);
        $snippets = [];
        foreach (ServerRules::FORMATS as $format) {
            $snippets[$format] = ServerRules::build($format, $tokens, $site->handle ?? 'site', $hostFilter);
        }
        return ['snippets' => $snippets, 'sharedHost' => $sharedHost];
    }

    /**
     * Host of a site. A relative base URL (e.g. `/de/`) lives on the host of the current request.
     */
    private function host(\craft\models\Site $site): ?string
    {
        $host = parse_url((string)$site->getBaseUrl(), PHP_URL_HOST);
        if (!$host) {
            $request = Craft::$app->getRequest();
            $host = $request->getIsConsoleRequest() ? null : $request->getHostName();
        }
        return $host ? strtolower($host) : null;
    }

    // robots.txt
    // -------------------------------------------------------------------------

    /**
     * @return array{serveRobots:bool,robotsBase:string,imprintUrl:string}
     */
    public function site(int $siteId): array
    {
        $row = (new Query())->from(Install::SITES)->where(['siteId' => $siteId])->one();
        return [
            'serveRobots' => (bool)($row['serveRobots'] ?? false),
            'robotsBase' => (string)($row['robotsBase'] ?? "User-agent: *\nDisallow:"),
            'imprintUrl' => (string)($row['imprintUrl'] ?? ''),
        ];
    }

    public function saveSite(int $siteId, bool $serveRobots, string $robotsBase, string $imprintUrl): void
    {
        Db::upsert(Install::SITES, [
            'siteId' => $siteId,
            'serveRobots' => $serveRobots,
            'robotsBase' => $robotsBase,
            'imprintUrl' => $imprintUrl ?: null,
        ]);
        Craft::$app->getCache()->delete(self::CACHE_ROBOTS_SITES);
    }

    /**
     * Sites for which the plugin answers /robots.txt. Cached, because it is asked on every front-end request.
     *
     * @return int[]
     */
    public function robotsSites(): array
    {
        $cache = Craft::$app->getCache();
        $ids = $cache->get(self::CACHE_ROBOTS_SITES);
        if (!is_array($ids)) {
            try {
                $ids = array_map('intval', (new Query())->select('siteId')->from(Install::SITES)->where(['serveRobots' => true])->column());
            } catch (\Throwable) {
                // tables not there yet (plugin being installed)
                return [];
            }
            $cache->set(self::CACHE_ROBOTS_SITES, $ids);
        }
        return $ids;
    }

    /**
     * The full robots.txt of a site: its base text, then the AI rules.
     */
    public function robotsTxt(int $siteId): string
    {
        $site = $this->site($siteId);
        $text = rtrim(str_replace("\r\n", "\n", $site['robotsBase']));
        $ai = $this->aiBlock($siteId);
        if ($ai === '') {
            return $text . "\n";
        }
        return ($text !== '' ? $text . "\n\n" : '') . $ai;
    }

    /**
     * Only the AI part: one group with every bot that is disallowed, and a comment with the link to the imprint.
     * Also for sites that build robots.txt themselves (`{{ trafficAiRobots() }}` in their template).
     */
    public function aiBlock(int $siteId): string
    {
        $tokens = [];
        foreach (array_keys(Bots::LIST) as $bot) {
            if ($this->effective($siteId, $bot)['robots']) {
                $tokens[] = $bot;
            }
        }
        if (!$tokens) {
            return '';
        }
        $lines = ['# AI services'];
        $imprint = $this->site($siteId)['imprintUrl'];
        if ($imprint !== '') {
            $lines[] = '# Automated access and use for AI training need our permission: ' . $imprint;
        }
        foreach ($tokens as $token) {
            $lines[] = 'User-agent: ' . $token;
        }
        $lines[] = 'Disallow: /';
        return implode("\n", $lines) . "\n";
    }

    /**
     * A static robots.txt in the web root is served by the web server and never reaches Craft.
     */
    public function staticRobotsFile(): ?string
    {
        $file = Craft::getAlias('@webroot/robots.txt', false);
        return $file && is_file($file) ? $file : null;
    }
}
