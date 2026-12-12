<?php

namespace pixelwerft\traffic;

use Craft;
use craft\base\Element;
use craft\base\ElementInterface;
use craft\base\Model;
use craft\elements\Category;
use craft\elements\Entry;
use craft\events\DefineHtmlEvent;
use craft\base\Plugin;
use craft\events\RegisterCpAlertsEvent;
use craft\events\RegisterCpNavItemsEvent;
use craft\events\RegisterUrlRulesEvent;
use craft\events\RegisterUserPermissionsEvent;
use craft\services\UserPermissions;
use craft\web\Application as WebApplication;
use craft\web\twig\variables\Cp as CpVariable;
use craft\web\UrlManager;
use pixelwerft\traffic\models\Settings;
use pixelwerft\traffic\services\Rules;
use pixelwerft\traffic\services\Reports;
use pixelwerft\traffic\services\Watch;
use pixelwerft\traffic\widgets\OverviewWidget;
use pixelwerft\traffic\widgets\RankedWidget;
use pixelwerft\traffic\widgets\ReportWidget;
use craft\events\RegisterComponentTypesEvent;
use craft\helpers\Cp;
use craft\helpers\FileHelper;
use craft\helpers\Html;
use craft\helpers\UrlHelper;
use craft\services\Dashboard;
use pixelwerft\traffic\sources\Ga4;
use pixelwerft\traffic\sources\SourceInterface;
use pixelwerft\traffic\web\twig\Extension;
use yii\base\Event;

/**
 * Traffic: Google Analytics 4 in the control panel, plus watching and controlling how AI services access the site.
 *
 * @property-read Watch $watch
 * @property-read Rules $rules
 * @property-read Ga4 $ga4
 * @property-read Reports $reports
 * @method Settings getSettings()
 */
class Traffic extends Plugin
{
    public const EDITION_LITE = 'lite';
    public const EDITION_PRO = 'pro';

    public const PERMISSION_VIEW = 'traffic-viewData';
    public const PERMISSION_RULES = 'traffic-manageAiRules';

    public static Traffic $plugin;

    public string $schemaVersion = '1.4.1';
    public bool $hasCpSettings = true;
    public bool $hasReadOnlyCpSettings = true;

    public static function config(): array
    {
        return [
            'components' => [
                'watch' => Watch::class,
                'rules' => Rules::class,
                'ga4' => Ga4::class,
                'reports' => Reports::class,
            ],
        ];
    }

    /**
     * Lite (free): AI watch, GA4 widgets and the sidebar block, for the primary site.
     * Pro: AI control (robots.txt, 403, the flag for bots that ignore robots.txt) and every site.
     *
     * Switching editions never loses data: AI requests are counted on every site in both editions, and the AI rules
     * stay in the database – Lite only stops applying them.
     */
    public static function editions(): array
    {
        return [
            self::EDITION_LITE,
            self::EDITION_PRO,
        ];
    }

    public function init(): void
    {
        parent::init();
        self::$plugin = $this;

        if (Craft::$app->getRequest()->getIsConsoleRequest()) {
            $this->controllerNamespace = 'pixelwerft\\traffic\\console\\controllers';
        }
        if (Craft::$app->getRequest()->getIsCpRequest()) {
            // the plugin's templates are only used in the control panel
            $this->dropStaleCompiledTemplates();
            $this->registerCpAlerts();
        }

        $this->registerPermissions();
        $this->registerNavItem();
        $this->registerCpRoutes();
        $this->registerSiteRoutes();
        $this->registerSidebar();
        Event::on(Dashboard::class, Dashboard::EVENT_REGISTER_WIDGET_TYPES, function(RegisterComponentTypesEvent $event) {
            $event->types[] = OverviewWidget::class;
            $event->types[] = ReportWidget::class;
            $event->types[] = RankedWidget::class;
        });
        Craft::$app->getView()->registerTwigExtension(new Extension());
        Event::on(\craft\services\Gc::class, \craft\services\Gc::EVENT_RUN, function() {
            \pixelwerft\traffic\helpers\RequestLog::cleanup($this->getSettings()->requestLogDays);
        });

        if (Craft::$app instanceof WebApplication) {
            Event::on(WebApplication::class, WebApplication::EVENT_BEFORE_REQUEST, function() {
                $this->watch->handleRequest();
            });
        }
    }

    /**
     * The analytics source. Google Analytics 4 for now; the interface leaves room for others.
     */
    public function source(): SourceInterface
    {
        return $this->ga4;
    }

    /**
     * Makes sure the control panel never works with compiled copies of the plugin's templates from another version.
     *
     * Craft keeps the compiled copy of a template as long as the template file is not newer than the copy. An update
     * installs the files with the date of the release, which can be older than a copy compiled from the previous
     * version in the meantime – and a page goes on showing its old version. So the plugin remembers its version and
     * the dates of its template files; when they change, the compiled templates are cleared once (as «Compiled
     * templates» in Craft's «Caches» utility does), and taken out of OPcache first.
     */
    private function dropStaleCompiledTemplates(): void
    {
        try {
            $seen = $this->getVersion();
            foreach (FileHelper::findFiles($this->getBasePath() . '/templates', ['only' => ['*.twig']]) as $file) {
                $seen .= '|' . $file . ':' . filemtime($file);
            }
            $seen = md5($seen);

            $marker = Craft::$app->getPath()->getRuntimePath() . '/traffic/templates-seen';
            if (@file_get_contents($marker) === $seen) {
                return;
            }
            // only if it can be remembered: otherwise every request would clear the templates again
            FileHelper::createDirectory(dirname($marker));
            if (@file_put_contents($marker, $seen, LOCK_EX) === false) {
                Craft::warning('Could not remember the state of the templates. Is the storage folder writable?', __METHOD__);
                return;
            }
            $compiled = Craft::$app->getPath()->getCompiledTemplatesPath(false);
            if (is_dir($compiled)) {
                foreach (FileHelper::findFiles($compiled, ['only' => ['*.php']]) as $file) {
                    FileHelper::invalidate($file);
                }
                FileHelper::clearDirectory($compiled);
            }
            Craft::info('The templates of the plugin changed: cleared the compiled templates.', __METHOD__);
        } catch (\Throwable $e) {
            Craft::warning('Could not check the compiled templates: ' . $e->getMessage(), __METHOD__);
        }
    }

    public function isPro(): bool
    {
        return $this->is(self::EDITION_PRO);
    }

    /**
     * Whether the figures of a site may be shown: every site in Pro, the primary site in Lite.
     */
    public function siteAllowed(int $siteId): bool
    {
        return $this->isPro() || $siteId === Craft::$app->getSites()->getPrimarySite()->id;
    }

    /**
     * Whether the installation has sites that only Pro shows.
     */
    public function hasLockedSites(): bool
    {
        return !$this->isPro() && count(Craft::$app->getSites()->getAllSites()) > 1;
    }

    public static function t(string $message, array $params = [], ?string $language = null): string
    {
        return Craft::t('traffic', $message, $params, $language);
    }

    /**
     * The item in the navigation, for users with the view permission.
     *
     * «AI rules» stays in the subnav in Lite too: the page explains what Pro adds.
     *
     * `hasCpSection` stays off: Craft would then also ask for its own permission «Access Traffic», and a group would
     * need two permissions for one thing. The pages are there whether the item shows or not.
     */
    public function getCpNavItem(): ?array
    {
        $user = Craft::$app->getUser();
        if (!$user->checkPermission(self::PERMISSION_VIEW)) {
            return null;
        }
        $item = [
            'label' => $this->name,
            'url' => 'traffic',
            'icon' => $this->getBasePath() . DIRECTORY_SEPARATOR . 'icon-mask.svg',
        ];
        $item['subnav'] = [
            'ai' => ['label' => self::t('AI'), 'url' => 'traffic/ai'],
        ];
        if ($user->checkPermission(self::PERMISSION_RULES)) {
            $item['subnav']['rules'] = ['label' => self::t('AI rules'), 'url' => 'traffic/rules'];
            if ($this->isPro()) {
                $item['subnav']['traces'] = ['label' => self::t('Traces'), 'url' => 'traffic/traces'];
            }
        }
        if ($user->getIsAdmin()) {
            $item['subnav']['settings'] = ['label' => self::t('Settings'), 'url' => 'settings/plugins/traffic'];
        }
        return $item;
    }

    /**
     * @inheritdoc
     */
    protected function createSettingsModel(): ?Model
    {
        return new Settings();
    }

    /**
     * @inheritdoc
     */
    protected function settingsHtml(): ?string
    {
        return Craft::$app->getView()->renderTemplate('traffic/settings', [
            'settings' => $this->getSettings(),
            'overridden' => array_keys(Craft::$app->getConfig()->getConfigFromFile($this->id)),
            'sites' => Craft::$app->getSites()->getAllSites(),
        ]);
    }

    private function registerPermissions(): void
    {
        Event::on(UserPermissions::class, UserPermissions::EVENT_REGISTER_PERMISSIONS, function(RegisterUserPermissionsEvent $event) {
            $event->permissions[] = [
                'heading' => self::t('Traffic'),
                'permissions' => [
                    self::PERMISSION_VIEW => [
                        'label' => self::t('View traffic data'),
                        'info' => self::t('Pages and widgets of the plugin, the block in the sidebar of the edit screens, and the item in the navigation when it is switched on.'),
                    ],
                    self::PERMISSION_RULES => [
                        'label' => self::t('Manage AI rules and robots.txt'),
                    ],
                ],
            ];
        });
    }

    /**
     * Adds the item when the setting «Show in the navigation» is on – after the sections of the site and the other
     * plugins, before GraphQL, Utilities and Settings.
     */
    /**
     * Warns on every CP page when the Traffic block in web/.htaccess no longer matches the AI rules.
     */
    private function registerCpAlerts(): void
    {
        Event::on(Cp::class, Cp::EVENT_REGISTER_ALERTS, function(RegisterCpAlertsEvent $event) {
            $user = Craft::$app->getUser();
            if ($user->getIsGuest() || !$this->isPro() || !$user->checkPermission(self::PERMISSION_RULES)) {
                return;
            }
            try {
                $outdated = $this->rules->outdatedHtaccess();
            } catch (\Throwable) {
                // tables not there yet (plugin being installed or updated)
                return;
            }
            if (!$outdated) {
                return;
            }
            $event->alerts[] = Html::encode(self::t('The AI bot rules in .htaccess are out of date ({sites}).', [
                'sites' => implode(', ', $outdated),
            ])) . ' ' . Html::a(self::t('Copy them again'), UrlHelper::cpUrl('traffic/rules', ['site' => $outdated[0]]));
        });
    }

    private function registerNavItem(): void
    {
        Event::on(CpVariable::class, CpVariable::EVENT_REGISTER_CP_NAV_ITEMS, function(RegisterCpNavItemsEvent $event) {
            if (!$this->getSettings()->showInNav || ($item = $this->getCpNavItem()) === null) {
                return;
            }
            $at = count($event->navItems);
            foreach ($event->navItems as $i => $navItem) {
                if (in_array($navItem['url'] ?? null, ['graphql', 'utilities', 'settings', 'plugin-store'], true)) {
                    $at = $i;
                    break;
                }
            }
            array_splice($event->navItems, $at, 0, [$item]);
        });
    }

    private function registerCpRoutes(): void
    {
        Event::on(UrlManager::class, UrlManager::EVENT_REGISTER_CP_URL_RULES, function(RegisterUrlRulesEvent $event) {
            $event->rules['traffic'] = 'traffic/ai/index';
            $event->rules['traffic/ai'] = 'traffic/ai/index';
            $event->rules['traffic/ai/bot/<bot:[^\/]+>'] = 'traffic/ai/bot';
            $event->rules['traffic/rules'] = 'traffic/rules/index';
            $event->rules['traffic/traces'] = 'traffic/traces/index';
        });
    }

    /**
     * /robots.txt, only for the sites where the plugin is asked to serve it – a site that builds it otherwise (a
     * template, another plugin) keeps its own.
     */
    private function registerSiteRoutes(): void
    {
        Event::on(UrlManager::class, UrlManager::EVENT_REGISTER_SITE_URL_RULES, function(RegisterUrlRulesEvent $event) {
            $site = Craft::$app->getSites()->getCurrentSite();
            if ($this->isPro() && in_array($site->id, $this->rules->robotsSites(), true)) {
                $event->rules['robots.txt'] = 'traffic/robots/index';
            }
        });
    }

    /**
     * The «Traffic» block in the sidebar of the edit screen of every element with a public URL (entries, categories,
     * others), where the setting «Sidebar block» allows it.
     */
    private function registerSidebar(): void
    {
        Event::on(Element::class, Element::EVENT_DEFINE_SIDEBAR_HTML, function(DefineHtmlEvent $event) {
            /** @var ElementInterface $element */
            $element = $event->sender;
            if (!Craft::$app->getRequest()->getIsCpRequest() || !Craft::$app->getUser()->checkPermission(self::PERMISSION_VIEW)) {
                return;
            }
            // a draft or revision shows the figures of the published page
            $page = $element->getIsDerivative() ? $element->getCanonical(true) : $element;
            if (!$page->id || !$page->getUrl() || !in_array($page->getStatus(), [Element::STATUS_ENABLED, Entry::STATUS_LIVE], true)) {
                return;
            }
            if (!$this->sidebarShows($page)) {
                return;
            }
            $event->html .= Craft::$app->getView()->renderTemplate('traffic/_sidebar/block', [
                'element' => $page,
                'locked' => !$this->siteAllowed($page->siteId),
            ]);
        });
    }

    private function sidebarShows(ElementInterface $element): bool
    {
        $sources = $this->getSettings()->sidebarSources;
        if (in_array('*', $sources, true)) {
            return true;
        }
        if ($element instanceof Entry) {
            $section = $element->getSection();
            return $section && in_array('section:' . $section->uid, $sources, true);
        }
        if ($element instanceof Category) {
            return in_array('group:' . $element->getGroup()->uid, $sources, true);
        }
        return false;
    }
}
