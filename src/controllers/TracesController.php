<?php

namespace pixelwerft\traffic\controllers;

use Craft;
use craft\web\Controller;
use pixelwerft\traffic\helpers\Notices;
use pixelwerft\traffic\Traffic;
use yii\web\Response;

/**
 * The reference of this installation, with a web search for it, where source notes with it went, and a check field
 * that finds it in a text copied from another site. Pro, for users who manage the AI rules.
 */
class TracesController extends Controller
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
        return $this->renderPage(null, null);
    }

    /**
     * Finds references in a pasted text: this installation's, or codes that only look like one.
     */
    public function actionCheck(): Response
    {
        $this->requirePostRequest();
        $text = (string)$this->request->getBodyParam('text', '');
        return $this->renderPage($text, Notices::findCodes($text));
    }

    /**
     * @param array<string,string>|null $found
     */
    private function renderPage(?string $text, ?array $found): Response
    {
        return $this->renderTemplate('traffic/traces/index', [
            'pro' => Traffic::$plugin->isPro(),
            'reference' => Notices::reference(),
            'traces' => Traffic::$plugin->watch->traces(),
            'text' => $text,
            'found' => $found,
            'sites' => Craft::$app->getSites(),
        ]);
    }
}
