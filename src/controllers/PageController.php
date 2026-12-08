<?php

namespace pixelwerft\traffic\controllers;

use Craft;
use craft\base\ElementInterface;
use craft\web\Controller;
use DateTime;
use pixelwerft\traffic\Traffic;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * The performance of one page, for the block in the sidebar of the edit screen. Loaded after the edit screen, so a
 * slow GA4 answer never holds up editing.
 */
class PageController extends Controller
{
    public const DAYS = 30;

    public function actionStats(): Response
    {
        $this->requirePermission(Traffic::PERMISSION_VIEW);
        $this->requireAcceptsJson();

        $elementId = (int)$this->request->getRequiredQueryParam('elementId');
        $siteId = (int)$this->request->getRequiredQueryParam('siteId');
        $element = Craft::$app->getElements()->getElementById($elementId, null, $siteId);
        if (!$element || !$element->getUrl()) {
            throw new NotFoundHttpException('Element not found');
        }
        if (!Traffic::$plugin->siteAllowed($element->siteId)) {
            throw new ForbiddenHttpException('The figures of this site are part of Traffic Pro.');
        }

        $tz = new \DateTimeZone(Craft::$app->getTimeZone());
        $to = new DateTime('today', $tz);
        $from = (clone $to)->modify('-' . (self::DAYS - 1) . ' days');
        $prevTo = (clone $from)->modify('-1 day');
        $prevFrom = (clone $prevTo)->modify('-' . (self::DAYS - 1) . ' days');
        $range = [$from->format('Y-m-d'), $to->format('Y-m-d')];

        $html = $this->getView()->renderTemplate('traffic/_sidebar/stats', [
            'element' => $element,
            'days' => self::DAYS,
            'ga4' => $this->ga4($element, $range, [$prevFrom->format('Y-m-d'), $prevTo->format('Y-m-d')]),
            'ga4Configured' => Traffic::$plugin->source()->isConfigured($siteId),
            'ai' => Traffic::$plugin->watch->report($siteId, $range[0], $range[1], $this->aiPath($element)),
            'aiUrl' => 'traffic/ai',
        ]);
        return $this->asJson(['html' => $html]);
    }

    /**
     * The path as the AI counters store it: relative to the site's base URL.
     */
    private function aiPath(ElementInterface $element): string
    {
        $uri = $element->uri ?? '';
        return Traffic::$plugin->watch->path($uri === '__home__' ? '' : $uri);
    }

    private function ga4(ElementInterface $element, array $range, array $previous): ?array
    {
        $source = Traffic::$plugin->source();
        if (!$source->isConfigured($element->siteId)) {
            return null;
        }
        // GA4 stores the full path; match it with and without the trailing slash
        $path = rtrim((string)parse_url($element->getUrl(), PHP_URL_PATH), '/');
        $filter = [['dimension' => 'pagePath', 'match' => 'regex', 'value' => preg_quote($path === '' ? '' : $path, null) . '/?']];
        $metrics = ['screenPageViews', 'activeUsers', 'userEngagementDuration'];

        $totals = $source->report($element->siteId, $metrics, [], $range[0], $range[1], $filter);
        if ($totals === null) {
            return null;
        }
        $before = $source->report($element->siteId, $metrics, [], $previous[0], $previous[1], $filter) ?? [];
        $daily = $source->report($element->siteId, ['screenPageViews'], ['date'], $range[0], $range[1], $filter, ['field' => 'date', 'desc' => false], 100) ?? [];
        $sources = $source->report($element->siteId, ['screenPageViews'], ['sessionSource'], $range[0], $range[1], $filter, ['field' => 'screenPageViews', 'desc' => true], 5) ?? [];

        $now = $totals[0] ?? ['screenPageViews' => 0, 'activeUsers' => 0, 'userEngagementDuration' => 0];
        $then = $before[0] ?? ['screenPageViews' => 0, 'activeUsers' => 0, 'userEngagementDuration' => 0];
        $byDate = [];
        foreach ($daily as $row) {
            $byDate[$row['date']] = (int)$row['screenPageViews'];
        }
        $days = [];
        $day = new DateTime($range[0]);
        $end = new DateTime($range[1]);
        while ($day <= $end) {
            $days[$day->format('Y-m-d')] = $byDate[$day->format('Ymd')] ?? 0;
            $day->modify('+1 day');
        }

        return [
            'views' => (int)$now['screenPageViews'],
            'users' => (int)$now['activeUsers'],
            'engagement' => $now['activeUsers'] ? (int)round($now['userEngagementDuration'] / $now['activeUsers']) : 0,
            'viewsBefore' => (int)$then['screenPageViews'],
            'usersBefore' => (int)$then['activeUsers'],
            'days' => $days,
            'sources' => $sources,
        ];
    }
}
