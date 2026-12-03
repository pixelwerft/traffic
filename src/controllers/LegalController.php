<?php

namespace pixelwerft\traffic\controllers;

use Craft;
use craft\web\Controller;
use pixelwerft\traffic\helpers\LegalTexts;
use pixelwerft\traffic\Traffic;
use yii\web\Response;

/**
 * Suggested legal texts to copy into the imprint and the privacy policy.
 */
class LegalController extends Controller
{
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
        $settings = Traffic::$plugin->getSettings();
        $params = [
            'organisation' => (string)$this->request->getQueryParam('organisation', Craft::$app->getSystemName()),
            'email' => (string)$this->request->getQueryParam('email', ''),
            'content' => (string)$this->request->getQueryParam('content', ''),
        ];
        $texts = [];
        foreach (LegalTexts::LANGUAGES as $language => $name) {
            $texts[$language] = ['name' => $name] + LegalTexts::build($language, $params, $settings->aiWatch, $settings->aiReferrals);
        }

        return $this->renderTemplate('traffic/legal/index', [
            'params' => $params,
            'texts' => $texts,
        ]);
    }
}
