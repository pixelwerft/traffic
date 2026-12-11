<?php

namespace pixelwerft\traffic\controllers;

use Craft;
use craft\helpers\UrlHelper;
use craft\web\Controller;
use pixelwerft\traffic\helpers\Bots;
use pixelwerft\traffic\Traffic;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\Response;

/**
 * The AI rules of a site and its robots.txt. Kept in the database, so they can be changed on a live server. Pro only;
 * Lite shows what Pro adds.
 */
class RulesController extends Controller
{
    public function beforeAction($action): bool
    {
        if (!parent::beforeAction($action)) {
            return false;
        }
        $this->requirePermission(Traffic::PERMISSION_RULES);
        return true;
    }

    public function actionIndex(): Response
    {
        if (!Traffic::$plugin->isPro()) {
            return $this->renderTemplate('traffic/rules/pro');
        }
        $sites = Craft::$app->getSites();
        $handle = $this->request->getQueryParam('site');
        $site = ($handle ? $sites->getSiteByHandle($handle) : null) ?? $sites->getPrimarySite();
        $rules = Traffic::$plugin->rules;

        return $this->renderTemplate('traffic/rules/index', [
            'site' => $site,
            'rules' => $rules->forSite($site->id),
            'robots' => $rules->site($site->id),
            'preview' => $rules->robotsTxt($site->id),
            'server' => $rules->serverRules($site->id),
            'staticFile' => $rules->staticRobotsFile(),
            'robotsUrl' => UrlHelper::siteUrl('robots.txt', null, null, $site->id),
            'bots' => Bots::LIST,
            'categories' => Bots::CATEGORIES,
            'catLabels' => Bots::labels(),
            'catInfo' => Bots::descriptions(),
            'controlOn' => Traffic::$plugin->getSettings()->aiControl,
        ]);
    }

    public function actionSave(): ?Response
    {
        $this->requirePostRequest();
        if (!Traffic::$plugin->isPro()) {
            throw new ForbiddenHttpException('AI rules are part of Traffic Pro.');
        }
        $siteId = (int)$this->request->getRequiredBodyParam('siteId');
        $site = Craft::$app->getSites()->getSiteById($siteId);
        if (!$site) {
            throw new BadRequestHttpException('Unknown site');
        }

        $posted = (array)$this->request->getBodyParam('rules', []);
        $rules = Traffic::$plugin->rules;
        $before = $rules->fingerprint($siteId);
        $rules->save($siteId, $this->collect($posted));
        $changed = $rules->fingerprint($siteId) !== $before;
        $rules->saveSite(
            $siteId,
            (bool)$this->request->getBodyParam('serveRobots'),
            (string)$this->request->getBodyParam('robotsBase', ''),
            trim((string)$this->request->getBodyParam('imprintUrl', '')),
        );

        // the server rules are copies: say so when the 403 rules changed
        $this->setSuccessFlash($changed
            ? Traffic::t('AI rules saved. The 403 rules changed – copy the server rules again where you use them.')
            : Traffic::t('AI rules saved.'));
        return $this->redirectToPostedUrl();
    }

    /**
     * @return array<string,array{robots:?bool,block:?bool}>
     */
    private function collect(array $posted): array
    {
        $rules = [];
        foreach (Bots::CATEGORIES as $category) {
            $key = "category:$category";
            $rules[$key] = [
                'robots' => !empty($posted[$key]['robots']) ? true : null,
                'block' => !empty($posted[$key]['block']) ? true : null,
            ];
        }
        foreach (array_keys(Bots::LIST) as $bot) {
            $key = "bot:$bot";
            $rules[$key] = [
                'robots' => $this->triState($posted[$key]['robots'] ?? ''),
                'block' => Bots::LIST[$bot]['robotsOnly'] ?? false ? null : $this->triState($posted[$key]['block'] ?? ''),
            ];
        }
        return $rules;
    }

    /**
     * '' follows the category, 'on' and 'off' override it.
     */
    private function triState(mixed $value): ?bool
    {
        return match ($value) {
            'on' => true,
            'off' => false,
            default => null,
        };
    }
}
