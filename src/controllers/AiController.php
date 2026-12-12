<?php

namespace pixelwerft\traffic\controllers;

use Craft;
use craft\models\Site;
use craft\web\Controller;
use DateTime;
use pixelwerft\traffic\helpers\Bots;
use pixelwerft\traffic\Traffic;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * The «AI» pages: what AI bots read and how many visitors AI services send.
 */
class AiController extends Controller
{
    public function beforeAction($action): bool
    {
        if (!parent::beforeAction($action)) {
            return false;
        }
        $this->requirePermission(Traffic::PERMISSION_VIEW);
        return true;
    }

    public function actionIndex(): Response
    {
        [$site, $from, $to, $search, $params, $presets] = $this->filters();
        $settings = Traffic::$plugin->getSettings();

        return $this->renderTemplate('traffic/ai/index', [
            'site' => $site,
            'from' => $from,
            'to' => $to,
            'search' => $search,
            'params' => $params,
            'presets' => $presets,
            'report' => Traffic::$plugin->watch->report($site?->id, $from, $to),
            'hours' => Traffic::$plugin->watch->hours($site?->id, $from, $to),
            'rhythm' => Traffic::$plugin->watch->rhythm($site?->id, $from, $to),
            'bots' => Bots::LIST,
            'categories' => Bots::CATEGORIES,
            'catLabels' => Bots::labels(),
            'catInfo' => Bots::descriptions(),
            'timeZone' => Craft::$app->getTimeZone(),
            'watching' => $settings->aiWatch,
            'referrals' => $settings->aiReferrals,
            'ga4Referrals' => $site ? Traffic::$plugin->watch->referralsFromGa4($site->id, $from, $to) : null,
            'ga4Configured' => $site && Traffic::$plugin->source()->isConfigured($site->id),
            'pro' => Traffic::$plugin->isPro(),
        ]);
    }

    public function actionBot(string $bot): Response
    {
        if (!isset(Bots::LIST[$bot])) {
            throw new NotFoundHttpException('Unknown bot');
        }
        [$site, $from, $to, $search, $params, $presets] = $this->filters();

        return $this->renderTemplate('traffic/ai/bot', [
            'site' => $site,
            'from' => $from,
            'to' => $to,
            'search' => $search,
            'params' => $params,
            'presets' => $presets,
            'bot' => $bot,
            'info' => Bots::LIST[$bot],
            'pages' => Traffic::$plugin->watch->pagesOf($site?->id, $from, $to, $bot),
            'hours' => Traffic::$plugin->watch->hours($site?->id, $from, $to, $bot),
            'lastSeen' => Traffic::$plugin->watch->lastSeen($site?->id, $bot),
            'rhythm' => Traffic::$plugin->watch->rhythm($site?->id, $from, $to, $bot)[$bot] ?? null,
            'catLabels' => Bots::labels(),
            'catInfo' => Bots::descriptions(),
            'timeZone' => Craft::$app->getTimeZone(),
            'rule' => $site && Traffic::$plugin->isPro() ? Traffic::$plugin->rules->effective($site->id, $bot) : null,
            // the answer can be changed right here (Pro, one site, permission to manage the rules)
            'canEdit' => $site && Traffic::$plugin->isPro() && empty(Bots::LIST[$bot]['robotsOnly'])
                && Craft::$app->getUser()->checkPermission(Traffic::PERMISSION_RULES),
            'ownAnswer' => $site ? (Traffic::$plugin->rules->forSite($site->id)["bot:$bot"]['answer'] ?? '') : '',
            'categoryAnswer' => $site ? (Traffic::$plugin->rules->forSite($site->id)['category:' . Bots::LIST[$bot]['category']]['answer'] ?? 'normal') : 'normal',
            'pro' => Traffic::$plugin->isPro(),
            // single requests with time and IP address, if the request log is on (free, like all figures)
            'requestLog' => Traffic::$plugin->getSettings()->requestLog,
            'requests' => \pixelwerft\traffic\helpers\RequestLog::read($bot, $site?->handle, $from, 100, $to, $search),
            'canRules' => Traffic::$plugin->isPro() && Craft::$app->getUser()->checkPermission(Traffic::PERMISSION_RULES),
        ]);
    }

    /**
     * Site (null: all sites), date range and search from the query string.
     *
     * The range comes as `from` and `to` (`Y-m-d`, both included); without them, `days` (the links of older versions)
     * or the last 30 days. At most three years, never past today.
     *
     * @return array{0:?Site,1:string,2:string,3:string,4:array<string,string>,5:array<string,array{label:string,from:string,to:string}>}
     *   site, from, to, search, the params for links that keep the filters, the presets
     */
    private function filters(): array
    {
        $request = $this->request;
        $handle = $request->getQueryParam('site');
        $sites = Craft::$app->getSites();
        if (count($sites->getAllSites()) === 1) {
            $site = $sites->getPrimarySite();
        } else {
            // several sites: all of them together unless one is picked
            $site = $handle && $handle !== 'all' ? $sites->getSiteByHandle($handle) : null;
        }

        $tz = new \DateTimeZone(Craft::$app->getTimeZone());
        $today = new DateTime('today', $tz);
        $from = $this->date($request->getQueryParam('from'), $tz);
        $to = $this->date($request->getQueryParam('to'), $tz);
        if (!$from && !$to) {
            $days = (int)$request->getQueryParam('days', 30);
            $days = $days >= 1 && $days <= 1096 ? $days : 30;
            $to = clone $today;
            $from = (clone $today)->modify('-' . ($days - 1) . ' days');
        }
        $to ??= clone $today;
        $from ??= (clone $to)->modify('-29 days');
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        if ($to > $today) {
            $to = clone $today;
        }
        if ($from > $to) {
            $from = clone $to;
        }
        $earliest = (clone $to)->modify('-1095 days');
        if ($from < $earliest) {
            $from = $earliest;
        }

        $search = mb_substr(trim((string)$request->getQueryParam('q', '')), 0, 100);
        $params = array_filter([
            'site' => $site ? $site->handle : (count($sites->getAllSites()) > 1 ? 'all' : null),
            'from' => $from->format('Y-m-d'),
            'to' => $to->format('Y-m-d'),
            'q' => $search,
        ], fn($v) => $v !== null && $v !== '');

        $month = (clone $today)->modify('first day of this month');
        $presets = [
            'thisMonth' => ['label' => Traffic::t('This month'), 'from' => $month->format('Y-m-d'), 'to' => $today->format('Y-m-d')],
            'lastMonth' => [
                'label' => Traffic::t('Last month'),
                'from' => (clone $month)->modify('-1 month')->format('Y-m-d'),
                'to' => (clone $month)->modify('-1 day')->format('Y-m-d'),
            ],
            'last90' => ['label' => Traffic::t('Last 90 days'), 'from' => (clone $today)->modify('-89 days')->format('Y-m-d'), 'to' => $today->format('Y-m-d')],
            'thisYear' => ['label' => Traffic::t('This year'), 'from' => $today->format('Y') . '-01-01', 'to' => $today->format('Y-m-d')],
        ];

        Traffic::$plugin->watch->search = $search !== '' ? $search : null;
        return [$site, $from->format('Y-m-d'), $to->format('Y-m-d'), $search, $params, $presets];
    }

    private function date(mixed $value, \DateTimeZone $tz): ?DateTime
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        $date = DateTime::createFromFormat('!Y-m-d', $value, $tz);
        return $date && $date->format('Y-m-d') === $value ? $date : null;
    }

    /**
     * The rows behind the figures as CSV: one line per day, site, bot or service, page and status code – for the same
     * site, range and search as the page (and the bot, from the page of a bot).
     */
    public function actionExport(): \craft\web\Response
    {
        [$site, $from, $to, $search] = $this->filters();
        $bot = $this->request->getQueryParam('bot');
        $bot = is_string($bot) && isset(Bots::LIST[$bot]) ? $bot : null;
        $rows = Traffic::$plugin->watch->exportRows($site?->id, $from, $to, $bot);

        $handles = [];
        foreach (Craft::$app->getSites()->getAllSites() as $s) {
            $handles[$s->id] = $s->handle;
        }
        $labels = Bots::labels();
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF"); // so Excel reads UTF-8
        fputcsv($out, [
            Traffic::t('Date'), Traffic::t('Site'), Traffic::t('Kind'), Traffic::t('Category'), Traffic::t('Bot or service'),
            Traffic::t('Vendor'), Traffic::t('Page'), Traffic::t('Status'), Traffic::t('Requests'),
            Traffic::t('Disallowed in robots.txt'), Traffic::t('Blocked (403)'),
        ], ',', '"', '');
        foreach ($rows as $row) {
            $isReferral = $row['kind'] === \pixelwerft\traffic\services\Watch::KIND_REFERRAL;
            fputcsv($out, [
                substr((string)$row['date'], 0, 10),
                $handles[(int)$row['siteId']] ?? $row['siteId'],
                $isReferral ? Traffic::t('Visit from an AI service') : Traffic::t('Bot request'),
                $isReferral ? '' : ($labels[$row['category']] ?? $row['category']),
                $row['agent'],
                $isReferral ? '' : (Bots::LIST[$row['agent']]['vendor'] ?? ''),
                $row['path'],
                $isReferral ? '' : $row['statusCode'],
                (int)$row['hits'],
                $isReferral ? '' : (int)$row['disallowedHits'],
                $isReferral ? '' : (int)$row['blockedHits'],
            ], ',', '"', '');
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        $name = 'traffic-ai-' . ($site ? $site->handle : 'all') . ($bot ? '-' . strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', $bot)) : '') . "-$from-$to.csv";
        return $this->response->sendContentAsFile($csv, $name, ['mimeType' => 'text/csv']);
    }
}
