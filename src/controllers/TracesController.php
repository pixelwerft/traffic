<?php

namespace pixelwerft\traffic\controllers;

use Craft;
use craft\web\Controller;
use pixelwerft\traffic\helpers\Notices;
use pixelwerft\traffic\Traffic;
use yii\web\Response;

/**
 * Traces of the reference codes in source notes: which bot got which code on which page, and a check field that finds
 * the codes in a text copied from another site. Pro, for users who manage the AI rules.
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
     * Finds the codes in a pasted text and shows where they came from.
     */
    public function actionCheck(): Response
    {
        $this->requirePostRequest();
        $text = (string)$this->request->getBodyParam('text', '');
        $found = Notices::findCodes($text);
        return $this->renderPage($text, $found);
    }

    /**
     * @param array<string,string>|null $found
     */
    private function renderPage(?string $text, ?array $found): Response
    {
        $watch = Traffic::$plugin->watch;
        $matches = [];
        if ($found) {
            foreach ($watch->traces(array_keys($found)) as $trace) {
                $matches[$trace['code']] = $trace;
            }
        }
        return $this->renderTemplate('traffic/traces/index', [
            'pro' => Traffic::$plugin->isPro(),
            'traces' => $watch->traces(),
            'text' => $text,
            'found' => $found,
            'matches' => $matches,
            'sites' => Craft::$app->getSites(),
        ]);
    }
}
