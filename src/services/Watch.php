<?php

namespace pixelwerft\traffic\services;

use Craft;
use craft\db\Query;
use craft\helpers\Db;
use craft\web\Response;
use DateTime;
use pixelwerft\traffic\helpers\Bots;
use pixelwerft\traffic\helpers\Referrals;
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

        // AI control is part of Pro; Standard only counts
        $control = $settings->aiControl && Traffic::$plugin->isPro();
        $bot = ($settings->aiWatch || $control) ? Bots::match($request->getUserAgent()) : null;
        if ($bot !== null) {
            $disallowed = false;
            $blocked = false;
            // robots.txt itself stays open, so a bot can read what it is asked to do
            if ($control && $path !== '/robots.txt') {
                $rule = Traffic::$plugin->rules->effective($site->id, $bot);
                $disallowed = $rule['robots'];
                $blocked = $rule['block'];
            }
            $category = Bots::category($bot) ?? Bots::TRAINING;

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
            $date = (new DateTime('now', new \DateTimeZone(Craft::$app->getTimeZone())))->format('Y-m-d');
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
        return (new Query())
            ->from(Install::DAILY)
            ->where(['between', 'date', $from, $to])
            ->andFilterWhere(['siteId' => $siteId]);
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
            'total' => array_sum(array_column($byBot, 'hits')),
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
