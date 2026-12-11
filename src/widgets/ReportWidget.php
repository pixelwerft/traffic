<?php

namespace pixelwerft\traffic\widgets;

use Craft;
use pixelwerft\traffic\Traffic;

/**
 * One metric as counter, line (per day), bar or pie (split by a dimension).
 */
class ReportWidget extends BaseWidget
{
    public const CHARTS = ['counter', 'line', 'bar', 'pie'];

    public string $metric = 'activeUsers';
    public string $chart = 'line';
    public string $dimension = 'deviceCategory';

    public static function displayName(): string
    {
        return Traffic::t('Traffic report');
    }

    public static function isSelectable(): bool
    {
        return parent::isSelectable() && static::ga4SetUp();
    }

    public function getTitle(): ?string
    {
        return Traffic::$plugin->reports->metrics()[$this->metric]['label'] ?? Traffic::t('Traffic report');
    }

    protected function defineRules(): array
    {
        $rules = parent::defineRules();
        $rules[] = [['metric'], 'in', 'range' => array_keys(Traffic::$plugin->reports->metrics())];
        $rules[] = [['chart'], 'in', 'range' => self::CHARTS];
        $rules[] = [['dimension'], 'in', 'range' => array_keys(Traffic::$plugin->reports->dimensions())];
        return $rules;
    }

    public function getSettingsHtml(): ?string
    {
        return $this->settingsCommon() . Craft::$app->getView()->renderTemplate('traffic/_widgets/settings-report', [
            'widget' => $this,
            'metrics' => Traffic::$plugin->reports->metrics(),
            'dimensions' => Traffic::$plugin->reports->dimensions(),
        ]);
    }

    public function renderBody(): string
    {
        [$from, $to, $prevFrom, $prevTo] = $this->range();
        $siteId = $this->siteId();
        $source = Traffic::$plugin->source();
        $data = null;
        if ($source->isConfigured($siteId)) {
            switch ($this->chart) {
                case 'counter':
                    $now = $source->report($siteId, [$this->metric], [], $from, $to);
                    $before = $source->report($siteId, [$this->metric], [], $prevFrom, $prevTo);
                    $data = $now === null ? null : ['value' => $now[0][$this->metric] ?? 0, 'before' => $before[0][$this->metric] ?? 0];
                    break;
                case 'line':
                    $rows = $source->report($siteId, [$this->metric], ['date'], $from, $to, [], ['field' => 'date', 'desc' => false], 400);
                    if ($rows !== null) {
                        $byDate = array_column($rows, $this->metric, 'date');
                        $points = [];
                        for ($d = new \DateTime($from); $d <= new \DateTime($to); $d->modify('+1 day')) {
                            $points[$d->format('Y-m-d')] = $byDate[$d->format('Ymd')] ?? 0;
                        }
                        $data = ['points' => $points];
                    }
                    break;
                default:
                    $rows = $source->report($siteId, [$this->metric], [$this->dimension], $from, $to, [], ['field' => $this->metric, 'desc' => true], 8);
                    if ($rows !== null) {
                        $slices = array_map(fn($r) => ['label' => (string)$r[$this->dimension], 'value' => $r[$this->metric]], $rows);
                        $data = ['slices' => $slices, 'total' => array_sum(array_column($slices, 'value'))];
                    }
            }
        }
        return Craft::$app->getView()->renderTemplate('traffic/_widgets/report', [
            'widget' => $this,
            'data' => $data,
            'configured' => $source->isConfigured($siteId),
            'format' => Traffic::$plugin->reports->metrics()[$this->metric]['format'] ?? 'number',
        ]);
    }
}
