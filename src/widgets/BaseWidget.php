<?php

namespace pixelwerft\traffic\widgets;

use Craft;
use craft\base\Widget;
use craft\helpers\Html;
use DateTime;
use pixelwerft\traffic\Traffic;

/**
 * Shared parts of the plugin's widgets: site, date range and loading the body after the dashboard (GA4 can take a
 * moment; the dashboard never waits for it).
 */
abstract class BaseWidget extends Widget
{
    public const RANGES = [7, 28, 30, 90, 365];

    public ?string $siteHandle = null;
    public int $days = 30;

    public static function isSelectable(): bool
    {
        return Craft::$app->getUser()->checkPermission(Traffic::PERMISSION_VIEW);
    }

    /**
     * Whether Google Analytics is set up for at least one site. Widgets that show nothing but GA4 figures are offered
     * only then.
     */
    protected static function ga4SetUp(): bool
    {
        $source = Traffic::$plugin->source();
        foreach (Craft::$app->getSites()->getAllSiteIds() as $siteId) {
            if ($source->isConfigured($siteId)) {
                return true;
            }
        }
        return false;
    }

    public static function icon(): ?string
    {
        return Craft::getAlias('@pixelwerft/traffic/icon-mask.svg');
    }

    protected function defineRules(): array
    {
        $rules = parent::defineRules();
        $rules[] = [['days'], 'in', 'range' => self::RANGES];
        $rules[] = [['siteHandle'], 'string'];
        return $rules;
    }

    public function siteId(): int
    {
        $sites = Craft::$app->getSites();
        // other sites are part of Pro; a widget set up in Pro falls back to the primary site in Lite
        $site = $this->siteHandle && Traffic::$plugin->isPro() ? $sites->getSiteByHandle($this->siteHandle) : null;
        return ($site ?? $sites->getPrimarySite())->id;
    }

    /**
     * @return array{0:string,1:string,2:string,3:string} from, to, previous from, previous to
     */
    public function range(): array
    {
        $tz = new \DateTimeZone(Craft::$app->getTimeZone());
        $to = new DateTime('today', $tz);
        $from = (clone $to)->modify('-' . ($this->days - 1) . ' days');
        $prevTo = (clone $from)->modify('-1 day');
        $prevFrom = (clone $prevTo)->modify('-' . ($this->days - 1) . ' days');
        return [$from->format('Y-m-d'), $to->format('Y-m-d'), $prevFrom->format('Y-m-d'), $prevTo->format('Y-m-d')];
    }

    public function getSubtitle(): ?string
    {
        $parts = [Traffic::t('Last {n} days', ['n' => $this->days])];
        if (count(Craft::$app->getSites()->getAllSites()) > 1) {
            $parts[] = Craft::t('site', Craft::$app->getSites()->getSiteById($this->siteId())->getName());
        }
        return implode(' · ', $parts);
    }

    /**
     * A placeholder; the content comes from `traffic/widgets/body`.
     */
    public function getBodyHtml(): ?string
    {
        if (!Craft::$app->getUser()->checkPermission(Traffic::PERMISSION_VIEW)) {
            return Html::tag('p', Traffic::t('You are not allowed to see traffic data.'), ['class' => 'light']);
        }
        return Craft::$app->getView()->renderTemplate('traffic/_widgets/lazy', ['widget' => $this]);
    }

    /**
     * The real content, rendered when the dashboard asks for it.
     */
    abstract public function renderBody(): string;

    protected function settingsCommon(): string
    {
        return Craft::$app->getView()->renderTemplate('traffic/_widgets/settings-common', [
            'widget' => $this,
            'ranges' => self::RANGES,
        ]);
    }

    /**
     * CSS classes for the look chosen in the settings (colour scheme, density, bars).
     */
    public function lookClasses(): string
    {
        $settings = Traffic::$plugin->getSettings();
        return implode(' ', array_filter([
            'tr-w',
            'tr-scheme-' . $settings->colourScheme,
            $settings->compact ? 'tr-compact' : null,
            $settings->slimBars ? 'tr-slim' : null,
        ]));
    }
}
