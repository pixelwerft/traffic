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
    public const RANGES = [7, 30, 90, 365];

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
        [$site, $days, $from, $to] = $this->filters();
        $settings = Traffic::$plugin->getSettings();

        return $this->renderTemplate('traffic/ai/index', [
            'site' => $site,
            'days' => $days,
            'ranges' => self::RANGES,
            'from' => $from,
            'to' => $to,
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
            'lockedSites' => Traffic::$plugin->hasLockedSites(),
        ]);
    }

    public function actionBot(string $bot): Response
    {
        if (!isset(Bots::LIST[$bot])) {
            throw new NotFoundHttpException('Unknown bot');
        }
        [$site, $days, $from, $to] = $this->filters();

        return $this->renderTemplate('traffic/ai/bot', [
            'site' => $site,
            'days' => $days,
            'ranges' => self::RANGES,
            'bot' => $bot,
            'from' => $from,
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
            'requests' => \pixelwerft\traffic\helpers\RequestLog::read($bot, $site?->handle, $from, 100),
            'canRules' => Traffic::$plugin->isPro() && Craft::$app->getUser()->checkPermission(Traffic::PERMISSION_RULES),
        ]);
    }

    /**
     * Site (null: all sites) and date range from the query string.
     *
     * @return array{0:?Site,1:int,2:string,3:string}
     */
    private function filters(): array
    {
        $request = $this->request;
        $handle = $request->getQueryParam('site');
        $sites = Craft::$app->getSites();
        if (count($sites->getAllSites()) === 1 || !Traffic::$plugin->isPro()) {
            // one site, or Lite: the primary site
            $site = $sites->getPrimarySite();
        } else {
            // several sites: all of them together unless one is picked
            $site = $handle && $handle !== 'all' ? $sites->getSiteByHandle($handle) : null;
        }
        $days = (int)$request->getQueryParam('days', 30);
        if (!in_array($days, self::RANGES, true)) {
            $days = 30;
        }
        $tz = new \DateTimeZone(Craft::$app->getTimeZone());
        $to = (new DateTime('now', $tz))->format('Y-m-d');
        $from = (new DateTime('now', $tz))->modify('-' . ($days - 1) . ' days')->format('Y-m-d');
        return [$site, $days, $from, $to];
    }
}
