<?php

namespace pixelwerft\traffic\controllers;

use Craft;
use craft\web\Controller;
use pixelwerft\traffic\Traffic;
use pixelwerft\traffic\widgets\BaseWidget;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * The body of a widget, loaded after the dashboard.
 */
class WidgetsController extends Controller
{
    public function actionBody(): Response
    {
        $this->requirePermission(Traffic::PERMISSION_VIEW);
        $this->requireAcceptsJson();
        // only the current user's own widgets
        $widget = Craft::$app->getDashboard()->getWidgetById((int)$this->request->getRequiredQueryParam('widgetId'));
        if (!$widget instanceof BaseWidget) {
            throw new NotFoundHttpException('Widget not found');
        }
        return $this->asJson(['html' => $widget->renderBody()]);
    }
}
