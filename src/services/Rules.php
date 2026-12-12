<?php

namespace pixelwerft\traffic\services;

use Craft;
use craft\db\Query;
use craft\helpers\Db;
use pixelwerft\traffic\helpers\Bots;
use pixelwerft\traffic\helpers\Notices;
use pixelwerft\traffic\helpers\ServerRules;
use pixelwerft\traffic\migrations\Install;
use yii\base\Component;
use yii\db\Expression;
use yii\helpers\IpHelper;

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
    private const CACHE_HTACCESS = 'traffic:htaccess-state';

    /** @var array<int,array<string,array{robots:?bool,block:?bool}>> */
    private array $memo = [];

    /** Answers to a bot: the page as usual, a 403, a notice instead of the page, or the page with a source note. */
    public const ANSWER_NORMAL = 'normal';
    public const ANSWER_BLOCK = 'block';
    public const ANSWER_NOTICE = 'notice';
    public const ANSWER_MARK = 'mark';
    public const ANSWERS = [self::ANSWER_NORMAL, self::ANSWER_BLOCK, self::ANSWER_NOTICE, self::ANSWER_MARK];

    /**
     * Exceptions: a partner sends a secret key in this header or URL parameter, or comes from a listed IP address or
     * range. The parameter is for fetchers whose headers nobody but their vendor controls (a chatbot fetching a link
     * pasted into it): the key travels in the link itself.
     */
    public const EXCEPTION_KEY = 'key';
    public const EXCEPTION_IP = 'ip';
    public const KEY_HEADER = 'X-Traffic-Key';
    public const KEY_PARAM = 'traffic_key';

    /** @var array<int,array<int,array<string,mixed>>> */
    private array $exceptionMemo = [];

    /**
     * @return array<string,array{robots:?bool,answer:?string}> keyed by `category:<name>` and `bot:<token>`
     */
    public function forSite(int $siteId): array
    {
        if (!isset($this->memo[$siteId])) {
            $rules = [];
            foreach ((new Query())->from(Install::RULES)->where(['siteId' => $siteId])->all() as $row) {
                $rules[$row['ruleKey']] = [
                    'robots' => $row['robots'] === null ? null : (bool)$row['robots'],
                    'answer' => in_array($row['answer'], self::ANSWERS, true) ? $row['answer'] : null,
                ];
            }
            $this->memo[$siteId] = $rules;
        }
        return $this->memo[$siteId];
    }

    /**
     * What applies to a bot on a site: its own setting where it has one, otherwise the one of its category.
     *
     * `block` is short for answer = block (403).
     *
     * @return array{robots:bool,answer:string,block:bool}
     */
    public function effective(int $siteId, string $bot): array
    {
        $rules = $this->forSite($siteId);
        $category = Bots::category($bot);
        $own = $rules["bot:$bot"] ?? ['robots' => null, 'answer' => null];
        $cat = $rules["category:$category"] ?? ['robots' => null, 'answer' => null];
        // tokens that exist only in robots.txt never send a request
        $answer = !empty(Bots::LIST[$bot]['robotsOnly']) ? self::ANSWER_NORMAL : ($own['answer'] ?? $cat['answer'] ?? self::ANSWER_NORMAL);
        return [
            // tools that do not read robots.txt are never listed there
            'robots' => empty(Bots::LIST[$bot]['noRobots']) && ($own['robots'] ?? $cat['robots'] ?? false),
            'answer' => $answer,
            'block' => $answer === self::ANSWER_BLOCK,
        ];
    }

    /**
     * @param array<string,array{robots:?bool,answer:?string}> $rules
     */
    public function save(int $siteId, array $rules): void
    {
        $db = Craft::$app->getDb();
        $transaction = $db->beginTransaction();
        try {
            Db::delete(Install::RULES, ['siteId' => $siteId]);
            foreach ($rules as $key => $rule) {
                if ($rule['robots'] === null && $rule['answer'] === null) {
                    continue;
                }
                Db::insert(Install::RULES, [
                    'siteId' => $siteId,
                    'ruleKey' => $key,
                    'robots' => $rule['robots'],
                    'answer' => $rule['answer'],
                ]);
            }
            $transaction->commit();
        } catch (\Throwable $e) {
            $transaction->rollBack();
            throw $e;
        }
        unset($this->memo[$siteId]);
        Craft::$app->getCache()->delete(self::CACHE_HTACCESS);
    }

    /**
     * Sets the answer of one bot on a site and leaves everything else as it is (from the page of the bot). Null: the
     * bot follows its category again.
     */
    public function saveBot(int $siteId, string $bot, ?string $answer): void
    {
        if (!isset(Bots::LIST[$bot]) || !empty(Bots::LIST[$bot]['robotsOnly'])) {
            return;
        }
        $answer = in_array($answer, self::ANSWERS, true) ? $answer : null;
        $key = "bot:$bot";
        $robots = $this->forSite($siteId)[$key]['robots'] ?? null;
        if ($robots === null && $answer === null) {
            Db::delete(Install::RULES, ['siteId' => $siteId, 'ruleKey' => $key]);
        } else {
            Db::upsert(Install::RULES, ['siteId' => $siteId, 'ruleKey' => $key, 'robots' => $robots, 'answer' => $answer]);
        }
        unset($this->memo[$siteId]);
        Craft::$app->getCache()->delete(self::CACHE_HTACCESS);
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
     * @return array{snippets:array<string,string>,sharedHost:bool,fingerprint:string,ruleName:string,htaccess:?string}
     */
    public function serverRules(int $siteId): array
    {
        $site = Craft::$app->getSites()->getSiteById($siteId);
        $handle = $site->handle ?? 'site';
        [$hostFilter, $sharedHost] = $this->hostFilter($siteId);
        $tokens = $this->blockedTokens($siteId);
        [$keys, $ips] = $this->allowLists($siteId);
        $fingerprint = ServerRules::fingerprint($tokens, $hostFilter, $keys, $ips);

        $snippets = [];
        foreach (ServerRules::FORMATS as $format) {
            $snippets[$format] = ServerRules::build($format, $tokens, $handle, $hostFilter, $keys, $ips);
        }
        return [
            'snippets' => $snippets,
            'sharedHost' => $sharedHost,
            'fingerprint' => $fingerprint,
            'ruleName' => ServerRules::ruleName($handle, $fingerprint),
            'htaccess' => $this->htaccessState()[$handle] ?? null,
        ];
    }

    /**
     * State of the current 403 rules of a site, as written into the header of its snippets.
     */
    public function fingerprint(int $siteId): string
    {
        [$keys, $ips] = $this->allowLists($siteId);
        return ServerRules::fingerprint($this->blockedTokens($siteId), $this->hostFilter($siteId)[0], $keys, $ips);
    }

    /**
     * Host condition for the server rules of a site, and whether the site shares its host with another site.
     *
     * @return array{0:?string,1:bool}
     */
    private function hostFilter(int $siteId): array
    {
        $sites = Craft::$app->getSites();
        $all = $sites->getAllSites();
        $site = $sites->getSiteById($siteId);
        $host = $site ? $this->host($site) : null;
        if (!$host || count($all) < 2) {
            return [null, false];
        }
        foreach ($all as $other) {
            if ($other->id !== $siteId && $this->host($other) === $host) {
                return [null, true];
            }
        }
        return [$host, false];
    }

    // .htaccess check
    // -------------------------------------------------------------------------

    /**
     * Traffic blocks found in web/.htaccess, by site handle: 'current' or 'outdated' (written for other rules, or for
     * rules without any 403 left). Apache only: the plugin cannot see the Nginx or Cloudflare configuration.
     *
     * Cached until .htaccess or the rules change.
     *
     * @return array<string,string>
     */
    public function htaccessState(): array
    {
        $file = Craft::getAlias('@webroot/.htaccess', false);
        if (!$file || !is_file($file)) {
            return [];
        }
        $mtime = (int)filemtime($file);
        $cache = Craft::$app->getCache();
        $cached = $cache->get(self::CACHE_HTACCESS);
        if (is_array($cached) && ($cached['mtime'] ?? null) === $mtime) {
            return $cached['state'];
        }

        $state = [];
        if (preg_match_all(ServerRules::HEADER_PATTERN, (string)file_get_contents($file), $matches, PREG_SET_ORDER)) {
            $sites = Craft::$app->getSites();
            foreach ($matches as $m) {
                $site = $sites->getSiteByHandle($m[1]);
                if (!$site) {
                    continue;
                }
                $current = ($m[2] ?? '') === $this->fingerprint($site->id) && $this->blockedTokens($site->id);
                $state[$site->handle] = $current ? 'current' : 'outdated';
            }
        }
        $cache->set(self::CACHE_HTACCESS, ['mtime' => $mtime, 'state' => $state]);
        return $state;
    }

    /**
     * Handles of the sites whose block in .htaccess no longer matches their rules.
     *
     * @return string[]
     */
    public function outdatedHtaccess(): array
    {
        return array_keys(array_filter($this->htaccessState(), fn($s) => $s === 'outdated'));
    }

    /**
     * Host of a site. A relative base URL (e.g. `/de/`) lives on the host of the primary site. Independent of the
     * current request, so the state of the rules is the same in the control panel and on the console.
     */
    private function host(\craft\models\Site $site): ?string
    {
        $host = parse_url((string)$site->getBaseUrl(), PHP_URL_HOST);
        if (!$host && !$site->primary) {
            $host = parse_url((string)Craft::$app->getSites()->getPrimarySite()->getBaseUrl(), PHP_URL_HOST);
        }
        return $host ? strtolower($host) : null;
    }

    // robots.txt
    // -------------------------------------------------------------------------

    /**
     * The notice and source note texts are the examples in the language of the site until someone changes them.
     *
     * @return array{serveRobots:bool,robotsBase:string,imprintUrl:string,noticeText:string,markText:string,markRef:bool,markHidden:bool}
     */
    public function site(int $siteId): array
    {
        $row = (new Query())->from(Install::SITES)->where(['siteId' => $siteId])->one();
        $language = Craft::$app->getSites()->getSiteById($siteId)?->language;
        return [
            'serveRobots' => (bool)($row['serveRobots'] ?? false),
            'robotsBase' => (string)($row['robotsBase'] ?? "User-agent: *\nDisallow:"),
            'imprintUrl' => (string)($row['imprintUrl'] ?? ''),
            'noticeText' => trim((string)($row['noticeText'] ?? '')) ?: Notices::exampleNotice($language),
            'markText' => trim((string)($row['markText'] ?? '')) ?: Notices::exampleMark($language),
            'markRef' => (bool)($row['markRef'] ?? true),
            'markHidden' => (bool)($row['markHidden'] ?? true),
        ];
    }

    public function saveSite(int $siteId, bool $serveRobots, string $robotsBase, string $imprintUrl, ?string $noticeText = null, ?string $markText = null, ?bool $markRef = null, ?bool $markHidden = null): void
    {
        $row = [
            'siteId' => $siteId,
            'serveRobots' => $serveRobots,
            'robotsBase' => $robotsBase,
            'imprintUrl' => $imprintUrl ?: null,
        ];
        if ($noticeText !== null) {
            $row['noticeText'] = trim($noticeText) ?: null;
        }
        if ($markText !== null) {
            $row['markText'] = trim($markText) ?: null;
        }
        if ($markRef !== null) {
            $row['markRef'] = $markRef;
        }
        if ($markHidden !== null) {
            $row['markHidden'] = $markHidden;
        }
        Db::upsert(Install::SITES, $row);
        Craft::$app->getCache()->delete(self::CACHE_ROBOTS_SITES);
    }

    // Exceptions
    // -------------------------------------------------------------------------

    /**
     * The exceptions of a site, oldest first.
     *
     * @return array<int,array{id:int,name:string,kind:string,value:string,lastDate:?string,hits:int}>
     */
    public function exceptions(int $siteId): array
    {
        if (!isset($this->exceptionMemo[$siteId])) {
            $this->exceptionMemo[$siteId] = (new Query())
                ->select(['id', 'name', 'kind', 'value', 'lastDate', 'hits'])
                ->from(Install::EXCEPTIONS)
                ->where(['siteId' => $siteId])
                ->orderBy(['id' => SORT_ASC])
                ->all();
        }
        return $this->exceptionMemo[$siteId];
    }

    /**
     * The exception a request falls under: its key (header or URL parameter) matches a key, or its IP lies in a listed
     * address or range.
     *
     * @return array<string,mixed>|null
     */
    public function exceptionFor(int $siteId, ?string $key, ?string $ip): ?array
    {
        foreach ($this->exceptions($siteId) as $exception) {
            if ($exception['kind'] === self::EXCEPTION_KEY) {
                if ($key !== null && $key !== '' && hash_equals($exception['value'], $key)) {
                    return $exception;
                }
            } elseif ($ip !== null && $ip !== '' && self::ipInRange($ip, $exception['value'])) {
                return $exception;
            }
        }
        return null;
    }

    /**
     * Counts a request let through by an exception.
     */
    public function touchException(int $id): void
    {
        try {
            $today = (new \DateTime('now', new \DateTimeZone(Craft::$app->getTimeZone())))->format('Y-m-d');
            Db::update(Install::EXCEPTIONS, [
                'lastDate' => $today,
                'hits' => new Expression('[[hits]] + 1'),
            ], ['id' => $id], [], false);
        } catch (\Throwable $e) {
            Craft::warning('Could not count an exception: ' . $e->getMessage(), __METHOD__);
        }
    }

    /**
     * Adds an exception. A key is made here; an IP address or range is checked.
     *
     * @return string|null an error message, or null when it was added
     */
    public function addException(int $siteId, string $name, string $kind, string $value = ''): ?string
    {
        $name = mb_substr(trim($name), 0, 64);
        if ($name === '') {
            return Craft::t('traffic', 'An exception needs a name, e.g. the partner it is for.');
        }
        if ($kind === self::EXCEPTION_KEY) {
            $value = bin2hex(random_bytes(20));
        } elseif ($kind === self::EXCEPTION_IP) {
            $value = strtolower(trim($value));
            if (!self::validRange($value)) {
                return Craft::t('traffic', '«{value}» is not an IP address or range (e.g. 203.0.113.7 or 203.0.113.0/24).', ['value' => $value]);
            }
        } else {
            return 'Unknown kind of exception';
        }
        Db::insert(Install::EXCEPTIONS, [
            'siteId' => $siteId,
            'name' => $name,
            'kind' => $kind,
            'value' => $value,
        ]);
        $this->forgetExceptions($siteId);
        return null;
    }

    /**
     * @param int[] $ids
     */
    public function deleteExceptions(int $siteId, array $ids): void
    {
        if ($ids) {
            Db::delete(Install::EXCEPTIONS, ['siteId' => $siteId, 'id' => $ids]);
            $this->forgetExceptions($siteId);
        }
    }

    private function forgetExceptions(int $siteId): void
    {
        unset($this->exceptionMemo[$siteId]);
        Craft::$app->getCache()->delete(self::CACHE_HTACCESS);
    }

    /**
     * Keys and IP ranges of a site, for the server rules.
     *
     * @return array{0:string[],1:string[]}
     */
    private function allowLists(int $siteId): array
    {
        $keys = $ips = [];
        foreach ($this->exceptions($siteId) as $exception) {
            if ($exception['kind'] === self::EXCEPTION_KEY) {
                $keys[] = $exception['value'];
            } else {
                $ips[] = $exception['value'];
            }
        }
        return [$keys, $ips];
    }

    public static function validRange(string $value): bool
    {
        $parts = explode('/', $value);
        if (count($parts) > 2 || !filter_var($parts[0], FILTER_VALIDATE_IP)) {
            return false;
        }
        if (count($parts) === 1) {
            return true;
        }
        $max = str_contains($parts[0], ':') ? 128 : 32;
        return ctype_digit($parts[1]) && (int)$parts[1] <= $max;
    }

    private static function ipInRange(string $ip, string $range): bool
    {
        try {
            if (!str_contains($range, '/')) {
                return inet_pton($ip) === inet_pton($range);
            }
            return IpHelper::inRange($ip, $range);
        } catch (\Throwable) {
            return false;
        }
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
