<?php

namespace pixelwerft\traffic\services;

use pixelwerft\traffic\Traffic;
use yii\base\Component;

/**
 * The reports behind the widgets: which GA4 metrics and dimensions they use, and the presets of the ranked list.
 */
class Reports extends Component
{
    /**
     * Metrics a report widget can show. Durations are seconds, rates 0–1.
     *
     * @return array<string,array{label:string,format:string}>
     */
    public function metrics(): array
    {
        return [
            'activeUsers' => ['label' => Traffic::t('Users'), 'format' => 'number'],
            'newUsers' => ['label' => Traffic::t('New users'), 'format' => 'number'],
            'sessions' => ['label' => Traffic::t('Sessions'), 'format' => 'number'],
            'screenPageViews' => ['label' => Traffic::t('Views'), 'format' => 'number'],
            'engagedSessions' => ['label' => Traffic::t('Engaged sessions'), 'format' => 'number'],
            'engagementRate' => ['label' => Traffic::t('Engagement rate'), 'format' => 'percent'],
            'bounceRate' => ['label' => Traffic::t('Bounce rate'), 'format' => 'percent'],
            'averageSessionDuration' => ['label' => Traffic::t('Average session duration'), 'format' => 'duration'],
            'screenPageViewsPerSession' => ['label' => Traffic::t('Views per session'), 'format' => 'decimal'],
            'keyEvents' => ['label' => Traffic::t('Key events'), 'format' => 'number'],
        ];
    }

    /**
     * Dimensions a report widget can split a metric by (bar and pie).
     *
     * @return array<string,string>
     */
    public function dimensions(): array
    {
        return [
            'sessionDefaultChannelGroup' => Traffic::t('Channel'),
            'deviceCategory' => Traffic::t('Device'),
            'country' => Traffic::t('Country'),
            'browser' => Traffic::t('Browser'),
            'operatingSystem' => Traffic::t('Operating system'),
            'newVsReturning' => Traffic::t('New vs returning'),
            'language' => Traffic::t('Language'),
        ];
    }

    /**
     * Presets of the ranked list: dimension, metric, optional filter.
     *
     * @return array<string,array{label:string,dimension:string,metric:string,filters?:array,flag?:bool}>
     */
    public function presets(): array
    {
        return [
            'topPages' => ['label' => Traffic::t('Top pages'), 'dimension' => 'pagePath', 'metric' => 'screenPageViews'],
            'entryPages' => ['label' => Traffic::t('Entry pages'), 'dimension' => 'landingPage', 'metric' => 'sessions'],
            'sources' => ['label' => Traffic::t('Sources'), 'dimension' => 'sessionSource', 'metric' => 'sessions'],
            'referrals' => ['label' => Traffic::t('Referrals'), 'dimension' => 'sessionSource', 'metric' => 'sessions',
                'filters' => [['dimension' => 'sessionMedium', 'match' => 'exact', 'value' => 'referral']]],
            'searchEngines' => ['label' => Traffic::t('Search engines'), 'dimension' => 'sessionSource', 'metric' => 'sessions',
                'filters' => [['dimension' => 'sessionMedium', 'match' => 'exact', 'value' => 'organic']]],
            'campaigns' => ['label' => Traffic::t('Campaigns'), 'dimension' => 'sessionCampaignName', 'metric' => 'sessions'],
            'countries' => ['label' => Traffic::t('Countries'), 'dimension' => 'country', 'metric' => 'activeUsers', 'flag' => true],
            'regions' => ['label' => Traffic::t('Regions'), 'dimension' => 'region', 'metric' => 'activeUsers'],
            'cities' => ['label' => Traffic::t('Cities'), 'dimension' => 'city', 'metric' => 'activeUsers'],
            'languages' => ['label' => Traffic::t('Languages'), 'dimension' => 'language', 'metric' => 'activeUsers'],
            'browsers' => ['label' => Traffic::t('Browsers'), 'dimension' => 'browser', 'metric' => 'activeUsers'],
            'operatingSystems' => ['label' => Traffic::t('Operating systems'), 'dimension' => 'operatingSystem', 'metric' => 'activeUsers'],
            'devices' => ['label' => Traffic::t('Devices'), 'dimension' => 'deviceCategory', 'metric' => 'activeUsers'],
            'screenResolutions' => ['label' => Traffic::t('Screen resolutions'), 'dimension' => 'screenResolution', 'metric' => 'activeUsers'],
            'newVsReturning' => ['label' => Traffic::t('New vs returning'), 'dimension' => 'newVsReturning', 'metric' => 'activeUsers'],
            'downloads' => ['label' => Traffic::t('Downloads'), 'dimension' => 'fileName', 'metric' => 'eventCount',
                'filters' => [['dimension' => 'eventName', 'match' => 'exact', 'value' => 'file_download']]],
            'keyEvents' => ['label' => Traffic::t('Key events (goals)'), 'dimension' => 'eventName', 'metric' => 'keyEvents'],
        ];
    }

    /**
     * Rows of a ranked list, with the share of the total. Null when the source does not answer.
     *
     * @return array{rows:array,total:float}|null
     */
    public function ranked(int $siteId, string $preset, string $from, string $to, int $limit): ?array
    {
        $p = $this->presets()[$preset] ?? $this->presets()['topPages'];
        $dimensions = [$p['dimension']];
        if (!empty($p['flag'])) {
            $dimensions[] = 'countryId';
        }
        $rows = Traffic::$plugin->source()->report($siteId, [$p['metric']], $dimensions, $from, $to, $p['filters'] ?? [], ['field' => $p['metric'], 'desc' => true], $limit + 5);
        if ($rows === null) {
            return null;
        }
        $out = [];
        foreach ($rows as $row) {
            $value = $row[$p['metric']];
            if ($value <= 0) {
                continue;
            }
            $out[] = [
                'label' => (string)$row[$p['dimension']],
                'value' => $value,
                'flag' => !empty($p['flag']) ? $this->flag((string)($row['countryId'] ?? '')) : null,
            ];
        }
        $out = array_slice($out, 0, $limit);
        return ['rows' => $out, 'total' => array_sum(array_column($out, 'value')), 'metric' => $p['metric']];
    }

    /**
     * A country flag as emoji, from the ISO code. No image files, nothing to license.
     */
    public function flag(string $countryId): ?string
    {
        if (!preg_match('/^[A-Z]{2}$/', $countryId)) {
            return null;
        }
        return mb_chr(0x1F1E6 + ord($countryId[0]) - 65) . mb_chr(0x1F1E6 + ord($countryId[1]) - 65);
    }
}
