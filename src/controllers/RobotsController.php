<?php

namespace pixelwerft\traffic\controllers;

use Craft;
use craft\web\Controller;
use pixelwerft\traffic\Traffic;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * Serves /robots.txt for sites where the plugin is asked to.
 */
class RobotsController extends Controller
{
    protected array|int|bool $allowAnonymous = true;

    public function actionIndex(): Response
    {
        if (!Traffic::$plugin->isPro()) {
            throw new NotFoundHttpException();
        }
        $site = Craft::$app->getSites()->getCurrentSite();
        $response = $this->response;
        $response->format = Response::FORMAT_RAW;
        $response->getHeaders()->set('Content-Type', 'text/plain; charset=utf-8');
        $response->content = Traffic::$plugin->rules->robotsTxt($site->id);
        return $response;
    }
}
