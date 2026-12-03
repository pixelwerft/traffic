<?php

namespace pixelwerft\traffic\controllers;

use Craft;
use craft\web\Controller;
use pixelwerft\traffic\Traffic;
use yii\web\Response;

/**
 * Connection check for the settings page.
 */
class Ga4Controller extends Controller
{
    public function actionDiagnose(): Response
    {
        $this->requireAdmin(false);
        $this->requireAcceptsJson();
        $results = [];
        foreach (Craft::$app->getSites()->getAllSites() as $site) {
            $results[] = [
                'site' => $site->name,
                'steps' => Traffic::$plugin->ga4->diagnose($site->id),
            ];
        }
        return $this->asJson(['sites' => $results]);
    }
}
