<?php

namespace pixelwerft\traffic\services;

use Craft;
use craft\db\Query;
use craft\helpers\Db;
use craft\web\Response;
use DateTime;
use pixelwerft\traffic\helpers\Bots;
use pixelwerft\traffic\helpers\Notices;
use pixelwerft\traffic\helpers\Referrals;
use pixelwerft\traffic\helpers\RequestLog;
use pixelwerft\traffic\helpers\StaticCache;
use pixelwerft\traffic\migrations\Install;
use pixelwerft\traffic\Traffic;
use yii\base\Component;
use yii\base\Event;
use yii\db\Expression;

/**
 * Watches the requests of the front end for AI bots and for visits referred by AI services, counts them per day and
 * applies the AI rules (403 for blocked bots).
 *
 * Runs on every front-end request, so it stays cheap: one regular expression on the user agent, and only for an AI
 * request a database write – after the response is sent.
 */
class Watch extends Component
{
    public const KIND_CRAWLER = 'crawler';
    public const KIND_REFERRAL = 'referral';
    public const CATEGORY_REFERRAL = 'referral';

    /**
     * Search of the «AI» pages: a bot or service (name or vendor) or a page (part of the path). Set by the controller;
     * every report below then only counts the matching rows.
     */
    public ?string $search = null;

    public function handleRequest(): void
    {
        $settings = Traffic::$plugin->getSettings();
        $request = Craft::$app->getRequest();
        if (
            $request->getIsConsoleRequest() ||
            $request->getIsCpRequest() ||
            $request->getIsActionRequest() ||
            !in_array($request->getMethod(), ['GET', 'HEAD'], true)
        ) {
            return;
        }

        $site = Craft::$app->getSites()->getCurrentSite();
        $path = $this->path($request->getPathInfo());

        // AI control is part of Pro; Lite only counts
        $control = $settings->aiControl && Traffic::$plugin->isPro();
        $bot = ($settings->aiWatch || $control || $settings->requestLog) ? $this->bot() : null;
        if ($bot !== null) {
            $disallowed = false;
            $answer = Rules::ANSWER_NORMAL;
            $exception = null;
            // robots.txt itself stays open, so a bot can read what it is asked to do
            if ($control && $path !== '/robots.txt') {
                $rule = Traffic::$plugin->rules->effective($site->id, $bot);
                $disallowed = $rule['robots'];
                $answer = $rule['answer'];
                // a partner with a key (header or link) or from a listed address gets the page as usual, whatever the
                // rules say. Checked even when the rules let the bot through anyway, so the rules page and the request
                // log show every visit of the partner.
                $key = $request->getHeaders()->get(Rules::KEY_HEADER) ?? $request->getQueryParam(Rules::KEY_PARAM);
                $exception = Traffic::$plugin->rules->exceptionFor(
                    $site->id,
                    is_string($key) ? $key : null,
                    $request->getUserIP(),
                );
                if ($exception !== null) {
                    $answer = Rules::ANSWER_NORMAL;
                    Traffic::$plugin->rules->touchException((int)$exception['id']);
                }
            }
            $blocked = $answer === Rules::ANSWER_BLOCK;
            $category = Bots::category($bot) ?? Bots::TRAINING;

            if ($settings->requestLog) {
                RequestLog::write([
                    'site' => $site->handle,
                    'ip' => (string)$request->getUserIP(),
                    'bot' => $bot,
                    'answer' => $answer,
                    'path' => $path,
                    'ua' => (string)$request->getUserAgent(),
                    'exception' => $exception['name'] ?? null,
                ], $settings->requestLogDays);
            }

            if ($answer === Rules::ANSWER_NOTICE) {
                if ($settings->aiWatch) {
                    $this->record($site->id, self::KIND_CRAWLER, $category, $bot, $path, 200, $disallowed, false);
                }
                $response = Craft::$app->getResponse();
                $this->noCache($response);
                $response->setStatusCode(200);
                $response->format = Response::FORMAT_RAW;
                $response->getHeaders()->set('Content-Type', 'text/html; charset=utf-8');
                $text = Notices::fill(Traffic::$plugin->rules->site($site->id)['noticeText'], $this->placeholders($site));
                $response->content = Notices::page($text, $this->pageUrl(), $site->language);
                Craft::$app->end();
            }

            if ($answer === Rules::ANSWER_MARK) {
                $this->markAfterPrepare($site, $bot, $path);
            }

            if ($blocked) {
                if ($settings->aiWatch) {
                    $this->record($site->id, self::KIND_CRAWLER, $category, $bot, $path, 403, $disallowed, true);
                }
                $response = Craft::$app->getResponse();
                $response->setStatusCode(403);
                $response->format = Response::FORMAT_RAW;
                $response->getHeaders()->set('Content-Type', 'text/plain; charset=utf-8');
                $response->content = "Access for {$bot} is not allowed on this site.\n";
                Craft::$app->end();
            }

            if ($settings->aiWatch) {
                $this->recordAfterSend($site->id, self::KIND_CRAWLER, $category, $bot, $path, $disallowed);
            }
            return;
        }

        if ($settings->aiReferrals) {
            $service = Referrals::match($request->getReferrer(), $request->getQueryParam('utm_source'));
            if ($service !== null) {
                $this->recordAfterSend($site->id, self::KIND_REFERRAL, self::CATEGORY_REFERRAL, $service, $path, false);
            }
        }
    }

    /**
     * The bot of the current request, or null. A scraper tool on the server itself is the site's own job (cache
     * warmer, cron, health check) and does not count.
     */
    private function bot(): ?string
    {
        $bot = Bots::match(Craft::$app->getRequest()->getUserAgent());
        if ($bot !== null && Bots::category($bot) === Bots::SCRAPER && $this->fromThisServer()) {
            return null;
        }
        return $bot;
    }

    /**
     * Whether the current request has to reach the plugin: a bot while bots are counted, logged or answered, or a
     * visit from an AI service while those are counted. Blitz asks before it answers from its cache.
     */
    public function needsCraft(): bool
    {
        $settings = Traffic::$plugin->getSettings();
        $request = Craft::$app->getRequest();
        if (
            !$settings->staticCacheBypass ||
            $request->getIsConsoleRequest() ||
            $request->getIsCpRequest() ||
            !in_array($request->getMethod(), ['GET', 'HEAD'], true)
        ) {
            return false;
        }
        if (($settings->aiWatch || $settings->requestLog || ($settings->aiControl && Traffic::$plugin->isPro())) && $this->bot() !== null) {
            return true;
        }
        return $settings->aiReferrals
            && Referrals::match($request->getReferrer(), $request->getQueryParam('utm_source')) !== null;
    }

    /**
     * The page as usual, with the source note before the end of the main content – only for a successful HTML page.
     */
    private function markAfterPrepare(\craft\models\Site $site, string $bot, string $path): void
    {
        $response = Craft::$app->getResponse();
        $this->noCache($response);
        $response->on(\yii\web\Response::EVENT_AFTER_PREPARE, function(Event $event) use ($site, $bot, $path) {
            /** @var \yii\web\Response $response */
            $response = $event->sender;
            $type = (string)$response->getHeaders()->get('Content-Type', '');
            if ($response->getStatusCode() !== 200 || !is_string($response->content) || ($type !== '' && !str_contains($type, 'text/html'))) {
                return;
            }
            $settings = Traffic::$plugin->rules->site($site->id);
            $text = Notices::pick(Notices::variants($settings['markText']), $bot . '|' . $path);
            $code = Notices::code($site->id, $bot, $path);
            if ($settings['markRef'] && !str_contains($text, '{code}')) {
                $text .= ' Ref. {code}';
            }
            $traced = str_contains($text, '{code}') || $settings['markHidden'];
            $text = Notices::fill($text, $this->placeholders($site) + ['code' => $code]);
            if ($settings['markHidden']) {
                $text .= Notices::hidden($code);
            }
            $response->content = Notices::mark($response->content, $text, $this->pageUrl());
            if ($traced) {
                $this->recordTrace($code, $site->id, $bot, $path);
            }
            // templates may have set their own cache headers in the meantime
            $this->noCache($response);
        });
    }

    /**
     * Keeps a reference code that went out, with bot, page and the first and last day.
     */
    private function recordTrace(string $code, int $siteId, string $bot, string $path): void
    {
        try {
            $today = (new DateTime('now', new \DateTimeZone(Craft::$app->getTimeZone())))->format('Y-m-d');
            Db::upsert(Install::TRACES, [
                'code' => $code,
                'siteId' => $siteId,
                'agent' => mb_substr($bot, 0, 64),
                'path' => $path,
                'firstDate' => $today,
                'lastDate' => $today,
                'hits' => 1,
            ], [
                'lastDate' => $today,
                'hits' => new Expression(Install::TRACES . '.[[hits]] + 1'),
            ]);
        } catch (\Throwable $e) {
            Craft::warning('Could not keep a trace: ' . $e->getMessage(), __METHOD__);
        }
    }

    /**
     * Traces, newest first, optionally only the given codes.
     *
     * @param string[]|null $codes
     * @return array<int,array<string,mixed>>
     */
    public function traces(?array $codes = null, int $limit = 200): array
    {
        $query = (new Query())->from(Install::TRACES)->orderBy(['lastDate' => SORT_DESC, 'id' => SORT_DESC])->limit($limit);
        if ($codes !== null) {
            $query->where(['code' => $codes ?: ['']]);
        }
        return $query->all();
    }

    /**
     * A notice or a marked page must never be kept by a cache and then served to people: no-store for browsers,
     * proxies and CDNs, and Blitz and Cache Booster (if installed) told not to keep this request.
     */
    private function noCache(\yii\web\Response $response): void
    {
        $headers = $response->getHeaders();
        $headers->set('Cache-Control', 'no-store, private');
        $headers->set('Pragma', 'no-cache');
        $headers->remove('Expires');
        StaticCache::skip();
    }

    /**
     * @return array{domain:string,url:string,site:string,date:string}
     */
    private function placeholders(\craft\models\Site $site): array
    {
        return [
            'domain' => (string)Craft::$app->getRequest()->getHostName(),
            'url' => $this->pageUrl(),
            'site' => (string)$site->getName(),
            'date' => Craft::$app->getFormatter()->asDate('now', 'short'),
        ];
    }

    /**
     * The address of the requested page, without query string.
     */
    private function pageUrl(): string
    {
        return (string)strtok(Craft::$app->getRequest()->getAbsoluteUrl(), '?');
    }

    /**
     * Whether the request comes from the server itself (loopback or the server's own address).
     */
    private function fromThisServer(): bool
    {
        $ip = Craft::$app->getRequest()->getUserIP();
        if ($ip === null) {
            return false;
        }
        if ($ip === '::1' || str_starts_with($ip, '127.')) {
            return true;
        }
        $own = $_SERVER['SERVER_ADDR'] ?? null;
        return $own !== null && $own === $ip;
    }

    /**
     * Counts once the response is sent, so the status code is known – also for a 404, which Craft's error handler
     * sends.
     */
    private function recordAfterSend(int $siteId, string $kind, string $category, string $agent, string $path, bool $disallowed): void
    {
        Craft::$app->getResponse()->on(\yii\web\Response::EVENT_AFTER_SEND, function(Event $event) use ($siteId, $kind, $category, $agent, $path, $disallowed) {
            /** @var \yii\web\Response $response */
            $response = $event->sender;
            $this->record($siteId, $kind, $category, $agent, $path, $response->getStatusCode(), $disallowed, false);
        });
    }

    public function record(int $siteId, string $kind, string $category, string $agent, string $path, int $statusCode, bool $disallowed, bool $blocked): void
    {
        try {
            $now = new DateTime('now', new \DateTimeZone(Craft::$app->getTimeZone()));
            $date = $now->format('Y-m-d');
            Db::upsert(Install::DAILY, [
                'date' => $date,
                'siteId' => $siteId,
                'kind' => $kind,
                'category' => $category,
                'agent' => mb_substr($agent, 0, 64),
                'path' => $path,
                'statusCode' => $statusCode,
                'dimHash' => md5(implode('|', [$kind, $category, $agent, $path, $statusCode])),
                'hits' => 1,
                'disallowedHits' => (int)$disallowed,
                'blockedHits' => (int)$blocked,
            ], [
                // qualified with the table: PostgreSQL finds a bare column name ambiguous in ON CONFLICT … DO UPDATE
                'hits' => new Expression(Install::DAILY . '.[[hits]] + 1'),
                'disallowedHits' => new Expression(Install::DAILY . '.[[disallowedHits]] + ' . (int)$disallowed),
                'blockedHits' => new Expression(Install::DAILY . '.[[blockedHits]] + ' . (int)$blocked),
            ]);
            if ($kind === self::KIND_CRAWLER) {
                Db::upsert(Install::HOURLY, [
                    'date' => $date,
                    'hour' => (int)$now->format('G'),
                    'siteId' => $siteId,
                    'category' => $category,
                    'agent' => mb_substr($agent, 0, 64),
                    'hits' => 1,
                    'blockedHits' => (int)$blocked,
                ], [
                    'hits' => new Expression(Install::HOURLY . '.[[hits]] + 1'),
                    'blockedHits' => new Expression(Install::HOURLY . '.[[blockedHits]] + ' . (int)$blocked),
                ]);
            }
        } catch (\Throwable $e) {
            Craft::warning('Could not count an AI request: ' . $e->getMessage(), __METHOD__);
        }
    }

    /**
     * The path as it is stored: with a leading slash, without query string, at most 255 characters.
     */
    public function path(string $pathInfo): string
    {
        return mb_substr('/' . ltrim($pathInfo, '/'), 0, 255);
    }

    // Reports
    // -------------------------------------------------------------------------

    private function base(?int $siteId, string $from, string $to): Query
    {
        $query = (new Query())
            ->from(Install::DAILY)
            ->where(['between', 'date', $from, $to])
            ->andFilterWhere(['siteId' => $siteId]);
        if ($this->search !== null) {
            $query->andWhere(['or', $this->like('agent'), ['agent' => $this->vendorTokens()], $this->like('path')]);
        }
        return $query;
    }

    /**
     * Case-insensitive «contains» on MySQL, MariaDB and PostgreSQL.
     */
    private function like(string $column): array
    {
        return [Craft::$app->getDb()->getIsPgsql() ? 'ilike' : 'like', $column, $this->search];
    }

    /**
     * Bots whose vendor matches the search («OpenAI» finds GPTBot, ChatGPT-User, OAI-SearchBot).
     *
     * @return string[]
     */
    private function vendorTokens(): array
    {
        $tokens = [];
        foreach (Bots::LIST as $token => $bot) {
            if (isset($bot['vendor']) && mb_stripos($bot['vendor'], (string)$this->search) !== false) {
                $tokens[] = $token;
            }
        }
        return $tokens ?: ['-'];
    }

    /**
     * For the hourly table, which has no pages: the bots that match the search in the daily rows.
     *
     * @return string[]|null null without a search
     */
    private function searchAgents(?int $siteId, string $from, string $to): ?array
    {
        if ($this->search === null) {
            return null;
        }
        return $this->base($siteId, $from, $to)->select(['agent'])->distinct()->column() ?: ['-'];
    }

    /**
     * The rows behind the figures, for the CSV export.
     *
     * @return array<int,array<string,mixed>>
     */
    public function exportRows(?int $siteId, string $from, string $to, ?string $agent = null): array
    {
        return $this->base($siteId, $from, $to)
            ->select(['date', 'siteId', 'kind', 'category', 'agent', 'path', 'statusCode', 'hits', 'disallowedHits', 'blockedHits'])
            ->andFilterWhere(['agent' => $agent])
            ->orderBy(['date' => SORT_ASC, 'siteId' => SORT_ASC, 'kind' => SORT_ASC, 'agent' => SORT_ASC, 'path' => SORT_ASC])
            ->all();
    }

    /**
     * Everything the «AI» page shows, for one site (or all) and a date range (`Y-m-d`, both included).
     */
    public function report(?int $siteId, string $from, string $to, ?string $path = null): array
    {
        $crawler = fn() => $this->base($siteId, $from, $to)->andWhere(['kind' => self::KIND_CRAWLER])->andFilterWhere(['path' => $path]);
        $referral = fn() => $this->base($siteId, $from, $to)->andWhere(['kind' => self::KIND_REFERRAL])->andFilterWhere(['path' => $path]);
        $sum = 'SUM([[hits]])';

        $byCategory = $crawler()
            ->select(['category', 'hits' => $sum, 'disallowed' => 'SUM([[disallowedHits]])', 'blocked' => 'SUM([[blockedHits]])'])
            ->groupBy(['category'])
            ->indexBy('category')
            ->all();

        $byBot = $crawler()
            ->select(['agent', 'category', 'hits' => $sum, 'disallowed' => 'SUM([[disallowedHits]])', 'blocked' => 'SUM([[blockedHits]])', 'pages' => 'COUNT(DISTINCT [[path]])', 'last' => 'MAX([[date]])'])
            ->groupBy(['agent', 'category'])
            ->orderBy(['hits' => SORT_DESC])
            ->all();

        $topPages = $path !== null ? [] : $crawler()
            ->select(['path', 'hits' => $sum, 'bots' => 'COUNT(DISTINCT [[agent]])'])
            ->groupBy(['path'])
            ->orderBy(['hits' => SORT_DESC])
            ->limit(25)
            ->all();

        $statusCodes = $crawler()
            ->select(['statusCode', 'hits' => $sum])
            ->groupBy(['statusCode'])
            ->orderBy(['hits' => SORT_DESC])
            ->all();

        $daily = $crawler()
            ->select(['date', 'category', 'hits' => $sum])
            ->groupBy(['date', 'category'])
            ->orderBy(['date' => SORT_ASC])
            ->all();

        $referrals = $referral()
            ->select(['agent', 'hits' => $sum, 'pages' => 'COUNT(DISTINCT [[path]])'])
            ->groupBy(['agent'])
            ->orderBy(['hits' => SORT_DESC])
            ->all();

        $referralPages = $path !== null ? [] : $referral()
            ->select(['path', 'hits' => $sum])
            ->groupBy(['path'])
            ->orderBy(['hits' => SORT_DESC])
            ->limit(15)
            ->all();

        return [
            'byCategory' => $byCategory,
            'byBot' => $byBot,
            'topPages' => $topPages,
            'statusCodes' => $statusCodes,
            'days' => $this->days($daily, $from, $to),
            'referrals' => $referrals,
            'referralPages' => $referralPages,
            // AI bots only; the general scraper tools are counted apart
            'total' => array_sum(array_map(fn($row) => $row['category'] === Bots::SCRAPER ? 0 : (int)$row['hits'], $byBot)),
            'scraperTotal' => (int)($byCategory[Bots::SCRAPER]['hits'] ?? 0),
            'referralTotal' => array_sum(array_column($referrals, 'hits')),
            'disallowedBots' => array_values(array_filter($byBot, fn($row) => (int)$row['disallowed'] > 0)),
        ];
    }

    /**
     * Sessions from AI services as GA4 sees them (source = the host of an AI service), per service. Null when GA4 is
     * not set up for the site or does not answer. Counts also visits to cached pages, but only where GA4 is allowed to
     * run (consent).
     *
     * @return array<int,array{agent:string,sessions:int,users:int}>|null
     */
    public function referralsFromGa4(int $siteId, string $from, string $to): ?array
    {
        $source = Traffic::$plugin->source();
        if (!$source->isConfigured($siteId)) {
            return null;
        }
        $hosts = array_map(fn($host) => preg_quote($host, null), array_keys(Referrals::HOSTS));
        $rows = $source->report($siteId, ['sessions', 'activeUsers'], ['sessionSource'], $from, $to, [
            ['dimension' => 'sessionSource', 'match' => 'regex', 'value' => '(.*\\.)?(' . implode('|', $hosts) . ')'],
        ], ['field' => 'sessions', 'desc' => true], 50);
        if ($rows === null) {
            return null;
        }
        $services = [];
        foreach ($rows as $row) {
            $name = Referrals::byHost((string)$row['sessionSource']) ?? (string)$row['sessionSource'];
            $services[$name] ??= ['agent' => $name, 'sessions' => 0, 'users' => 0];
            $services[$name]['sessions'] += (int)$row['sessions'];
            $services[$name]['users'] += (int)$row['activeUsers'];
        }
        usort($services, fn($a, $b) => $b['sessions'] <=> $a['sessions']);
        return $services;
    }

    /**
     * When AI bots come: requests per hour of the day (by category) and per weekday and hour, for one site (or all) and
     * a date range, optionally for one bot. Hours in the system time zone. `since` is the first day with hourly
     * counters (null: none yet) – they start with version 1.2.0, earlier days are counted per day only.
     *
     * @return array{hours:array<int,array<string,int>>,week:array<int,array<int,int>>,max:int,weekMax:int,total:int,peak:?int,since:?string}
     */
    public function hours(?int $siteId, string $from, string $to, ?string $agent = null): array
    {
        $rows = (new Query())
            ->from(Install::HOURLY)
            ->select(['date', 'hour', 'category', 'hits' => 'SUM([[hits]])'])
            ->where(['between', 'date', $from, $to])
            ->andFilterWhere(['siteId' => $siteId, 'agent' => $agent])
            ->andFilterWhere(['agent' => $this->searchAgents($siteId, $from, $to)])
            ->groupBy(['date', 'hour', 'category'])
            ->all();

        $hours = array_fill(0, 24, array_fill_keys(Bots::CATEGORIES, 0) + ['total' => 0]);
        $week = array_fill(1, 7, array_fill(0, 24, 0));
        foreach ($rows as $row) {
            $hour = (int)$row['hour'];
            $hits = (int)$row['hits'];
            if (isset($hours[$hour][$row['category']])) {
                $hours[$hour][$row['category']] += $hits;
            }
            $hours[$hour]['total'] += $hits;
            $weekday = (int)(new DateTime(substr((string)$row['date'], 0, 10)))->format('N');
            $week[$weekday][$hour] += $hits;
        }

        $totals = array_column($hours, 'total');
        $max = max($totals);
        $since = (new Query())
            ->from(Install::HOURLY)
            ->andFilterWhere(['siteId' => $siteId])
            ->min('[[date]]');

        return [
            'hours' => $hours,
            'week' => $week,
            'max' => $max,
            'weekMax' => max(array_map('max', $week)),
            'total' => array_sum($totals),
            'peak' => $max > 0 ? array_search($max, $totals, true) : null,
            'since' => $since ? substr((string)$since, 0, 10) : null,
        ];
    }

    /**
     * The rhythm of each bot in a range, from the hourly counters: whether it comes regularly around the same hour, all
     * day long, or now and then.
     *
     * - `regular`: on at least half of the days, and on most of those days within the same three hours
     * - `allDay`: on average twelve or more different hours a day
     * - `irregular`: anything else with at least three days
     * - `few`: fewer than three days – too little to say
     *
     * @return array<string,array{type:string,days:int,of:int,hour:?int}> by bot
     */
    public function rhythm(?int $siteId, string $from, string $to, ?string $agent = null): array
    {
        $since = (new Query())->from(Install::HOURLY)->andFilterWhere(['siteId' => $siteId])->min('[[date]]');
        if (!$since) {
            return [];
        }
        $start = max($from, substr((string)$since, 0, 10));
        $of = (int)(new DateTime($start))->diff(new DateTime($to))->days + 1;

        $rows = (new Query())
            ->from(Install::HOURLY)
            ->select(['agent', 'date', 'hour'])
            ->where(['between', 'date', $start, $to])
            ->andFilterWhere(['siteId' => $siteId, 'agent' => $agent])
            ->groupBy(['agent', 'date', 'hour'])
            ->all();

        // per bot: the hours of each day
        $byBot = [];
        foreach ($rows as $row) {
            $byBot[$row['agent']][substr((string)$row['date'], 0, 10)][(int)$row['hour']] = true;
        }

        $result = [];
        foreach ($byBot as $bot => $days) {
            $active = count($days);
            $type = 'few';
            $peak = null;
            if ($active >= 3) {
                $hoursPerDay = array_sum(array_map('count', $days)) / $active;
                // the hour on whose window (one hour before and after) most days fall
                $best = 0;
                for ($h = 0; $h < 24; $h++) {
                    $window = [($h + 23) % 24, $h, ($h + 1) % 24];
                    $n = count(array_filter($days, fn($hours) => array_intersect_key($hours, array_flip($window)) !== []));
                    // prefer the hour that itself has the most days
                    $own = count(array_filter($days, fn($hours) => isset($hours[$h])));
                    if ($n > $best || ($n === $best && $peak !== null && $own > count(array_filter($days, fn($hours) => isset($hours[$peak]))))) {
                        $best = $n;
                        $peak = $h;
                    }
                }
                if ($hoursPerDay >= 12) {
                    $type = 'allDay';
                    $peak = null;
                } elseif ($active / $of >= 0.5 && $best / $active >= 0.6) {
                    $type = 'regular';
                } else {
                    $type = 'irregular';
                    $peak = null;
                }
            }
            $result[$bot] = ['type' => $type, 'days' => $active, 'of' => $of, 'hour' => $peak];
        }
        return $result;
    }

    /**
     * Day and hour of the last request of a bot (from the hourly counters), or null.
     *
     * @return array{date:string,hour:int}|null
     */
    public function lastSeen(?int $siteId, string $agent): ?array
    {
        $row = (new Query())
            ->from(Install::HOURLY)
            ->select(['date', 'hour'])
            ->where(['agent' => $agent])
            ->andFilterWhere(['siteId' => $siteId])
            ->orderBy(['date' => SORT_DESC, 'hour' => SORT_DESC])
            ->one();
        return $row ? ['date' => substr((string)$row['date'], 0, 10), 'hour' => (int)$row['hour']] : null;
    }

    /**
     * Pages a bot read, for the drill-down on the «AI» page.
     */
    public function pagesOf(?int $siteId, string $from, string $to, string $agent): array
    {
        return $this->base($siteId, $from, $to)
            ->select(['path', 'statusCode', 'hits' => 'SUM([[hits]])'])
            ->andWhere(['kind' => self::KIND_CRAWLER, 'agent' => $agent])
            ->groupBy(['path', 'statusCode'])
            ->orderBy(['hits' => SORT_DESC])
            ->limit(100)
            ->all();
    }

    /**
     * One row per day of the range, with the hits per category (0 where nothing came).
     */
    private function days(array $rows, string $from, string $to): array
    {
        $days = [];
        $period = new \DatePeriod(new DateTime($from), new \DateInterval('P1D'), (new DateTime($to))->modify('+1 day'));
        foreach ($period as $day) {
            $days[$day->format('Y-m-d')] = array_fill_keys(Bots::CATEGORIES, 0) + ['total' => 0];
        }
        foreach ($rows as $row) {
            $date = substr((string)$row['date'], 0, 10);
            if (isset($days[$date][$row['category']])) {
                $days[$date][$row['category']] += (int)$row['hits'];
                $days[$date]['total'] += (int)$row['hits'];
            }
        }
        return $days;
    }
}
