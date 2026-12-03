<?php

namespace pixelwerft\traffic\widgets;

use Craft;
use pixelwerft\traffic\Traffic;

/**
 * Key figures of the site compared with the period before, users per day, and the AI figures.
 */
class OverviewWidget extends BaseWidget
{
    public static function displayName(): string
    {
        return Traffic::t('Traffic overview');
    }

    public function getTitle(): ?string
    {
        return Traffic::t('Traffic overview');
    }

    public function getSettingsHtml(): ?string
    {
        return $this->settingsCommon();
    }

    public function renderBody(): string
    {
        [$from, $to, $prevFrom, $prevTo] = $this->range();
        $siteId = $this->siteId();
        $source = Traffic::$plugin->source();
        $metrics = ['activeUsers', 'sessions', 'screenPageViews', 'engagementRate', 'averageSessionDuration'];

        $ga4 = null;
        if ($source->isConfigured($siteId)) {
            $now = $source->report($siteId, $metrics, [], $from, $to);
            if ($now !== null) {
                $before = $source->report($siteId, $metrics, [], $prevFrom, $prevTo) ?? [];
                $daily = $source->report($siteId, ['activeUsers'], ['date'], $from, $to, [], ['field' => 'date', 'desc' => false], 400) ?? [];
                $byDate = array_column($daily, 'activeUsers', 'date');
                $days = [];
                for ($d = new \DateTime($from); $d <= new \DateTime($to); $d->modify('+1 day')) {
                    $days[$d->format('Y-m-d')] = (int)($byDate[$d->format('Ymd')] ?? 0);
                }
                $ga4 = ['now' => $now[0] ?? [], 'before' => $before[0] ?? [], 'days' => $days];
            }
        }

        $ai = Traffic::$plugin->watch->report($siteId, $from, $to);
        return Craft::$app->getView()->renderTemplate('traffic/_widgets/overview', [
            'widget' => $this,
            'ga4' => $ga4,
            'configured' => $source->isConfigured($siteId),
            'metrics' => Traffic::$plugin->reports->metrics(),
            'keys' => $metrics,
            'ai' => $ai,
            'siteHandle' => Craft::$app->getSites()->getSiteById($siteId)->handle,
        ]);
    }
}
