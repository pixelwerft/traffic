<?php

namespace pixelwerft\traffic\controllers;

use Craft;
use craft\helpers\UrlHelper;
use craft\web\Controller;
use pixelwerft\traffic\helpers\Bots;
use pixelwerft\traffic\services\Rules;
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
            'exceptions' => $rules->exceptions($site->id),
            'siteHost' => parse_url((string)$site->getBaseUrl(), PHP_URL_HOST) ?: Craft::$app->getRequest()->getHostName(),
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
        $rules->deleteExceptions($siteId, array_map('intval', (array)$this->request->getBodyParam('exceptionsDelete', [])));
        $new = (array)$this->request->getBodyParam('exception', []);
        $error = null;
        if (trim((string)($new['name'] ?? '')) !== '' || trim((string)($new['ip'] ?? '')) !== '') {
            $kind = ($new['kind'] ?? '') === Rules::EXCEPTION_IP ? Rules::EXCEPTION_IP : Rules::EXCEPTION_KEY;
            $error = $rules->addException($siteId, (string)($new['name'] ?? ''), $kind, (string)($new['ip'] ?? ''));
        }
        $changed = $rules->fingerprint($siteId) !== $before;
        $rules->saveSite(
            $siteId,
            (bool)$this->request->getBodyParam('serveRobots'),
            (string)$this->request->getBodyParam('robotsBase', ''),
            trim((string)$this->request->getBodyParam('imprintUrl', '')),
            (string)$this->request->getBodyParam('noticeText', ''),
            (string)$this->request->getBodyParam('markText', ''),
            (bool)$this->request->getBodyParam('markRef'),
            (bool)$this->request->getBodyParam('markHidden'),
        );

        if ($error !== null) {
            $this->setFailFlash($error);
        }
        // the server rules are copies: say so when the 403 rules changed
        $this->setSuccessFlash($changed
            ? Traffic::t('AI rules saved. The 403 rules changed – copy the server rules again where you use them.')
            : Traffic::t('AI rules saved.'));
        return $this->redirectToPostedUrl();
    }

    /**
     * The answer of one bot, from the page of that bot.
     */
    public function actionSaveBot(): ?Response
    {
        $this->requirePostRequest();
        if (!Traffic::$plugin->isPro()) {
            throw new ForbiddenHttpException('AI rules are part of Traffic Pro.');
        }
        $siteId = (int)$this->request->getRequiredBodyParam('siteId');
        $bot = (string)$this->request->getRequiredBodyParam('bot');
        if (!Craft::$app->getSites()->getSiteById($siteId) || !isset(Bots::LIST[$bot])) {
            throw new BadRequestHttpException('Unknown site or bot');
        }

        $rules = Traffic::$plugin->rules;
        $before = $rules->fingerprint($siteId);
        $rules->saveBot($siteId, $bot, $this->answer($this->request->getBodyParam('answer', '')));
        $changed = $rules->fingerprint($siteId) !== $before;

        $this->setSuccessFlash($changed
            ? Traffic::t('Answer for {bot} saved. The 403 rules changed – copy the server rules again where you use them.', ['bot' => $bot])
            : Traffic::t('Answer for {bot} saved.', ['bot' => $bot]));
        return $this->redirectToPostedUrl();
    }

    /**
     * @return array<string,array{robots:?bool,answer:?string}>
     */
    private function collect(array $posted): array
    {
        $rules = [];
        foreach (Bots::CATEGORIES as $category) {
            $key = "category:$category";
            $answer = $this->answer($posted[$key]['answer'] ?? '');
            $rules[$key] = [
                'robots' => !empty($posted[$key]['robots']) ? true : null,
                // «normal» is what a category does anyway
                'answer' => $answer === Rules::ANSWER_NORMAL ? null : $answer,
            ];
        }
        foreach (array_keys(Bots::LIST) as $bot) {
            $key = "bot:$bot";
            $rules[$key] = [
                'robots' => $this->triState($posted[$key]['robots'] ?? ''),
                'answer' => Bots::LIST[$bot]['robotsOnly'] ?? false ? null : $this->answer($posted[$key]['answer'] ?? ''),
            ];
        }
        return $rules;
    }

    /**
     * One of the answers, or null ('': as the category).
     */
    private function answer(mixed $value): ?string
    {
        return in_array($value, Rules::ANSWERS, true) ? $value : null;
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
