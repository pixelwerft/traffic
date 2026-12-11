<?php

namespace pixelwerft\traffic\widgets;

use Craft;
use pixelwerft\traffic\Traffic;

/**
 * A ranked list from a preset: top pages, sources, referrals, search engines, countries, browsers, downloads, …
 */
class RankedWidget extends BaseWidget
{
    public string $preset = 'topPages';
    public int $limit = 10;

    public static function displayName(): string
    {
        return Traffic::t('Traffic ranking');
    }

    public static function isSelectable(): bool
    {
        return parent::isSelectable() && static::ga4SetUp();
    }

    public function getTitle(): ?string
    {
        return Traffic::$plugin->reports->presets()[$this->preset]['label'] ?? Traffic::t('Traffic ranking');
    }

    protected function defineRules(): array
    {
        $rules = parent::defineRules();
        $rules[] = [['preset'], 'in', 'range' => array_keys(Traffic::$plugin->reports->presets())];
        $rules[] = [['limit'], 'integer', 'min' => 3, 'max' => 50];
        return $rules;
    }

    public function getSettingsHtml(): ?string
    {
        return $this->settingsCommon() . Craft::$app->getView()->renderTemplate('traffic/_widgets/settings-ranked', [
            'widget' => $this,
            'presets' => Traffic::$plugin->reports->presets(),
        ]);
    }

    public function renderBody(): string
    {
        [$from, $to] = $this->range();
        $siteId = $this->siteId();
        $configured = Traffic::$plugin->source()->isConfigured($siteId);
        return Craft::$app->getView()->renderTemplate('traffic/_widgets/ranked', [
            'widget' => $this,
            'data' => $configured ? Traffic::$plugin->reports->ranked($siteId, $this->preset, $from, $to, $this->limit) : null,
            'configured' => $configured,
            'metricLabel' => Traffic::$plugin->reports->metrics()[Traffic::$plugin->reports->presets()[$this->preset]['metric'] ?? '']['label'] ?? '',
        ]);
    }
}
