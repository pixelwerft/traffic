<?php

namespace pixelwerft\traffic\console\controllers;

use Craft;
use craft\console\Controller;
use craft\helpers\Console;
use pixelwerft\traffic\Traffic;
use yii\console\ExitCode;

/**
 * Google Analytics 4 from the command line.
 */
class Ga4Controller extends Controller
{
    /**
     * Checks the connection to GA4 for every site (or one: --site=handle), step by step.
     */
    public string $site = '';

    public function options($actionID): array
    {
        return array_merge(parent::options($actionID), ['site']);
    }

    public function actionCheck(): int
    {
        $sites = $this->site !== ''
            ? array_filter([Craft::$app->getSites()->getSiteByHandle($this->site)])
            : Craft::$app->getSites()->getAllSites();
        if (!$sites) {
            $this->stderr("Unknown site: {$this->site}\n", Console::FG_RED);
            return ExitCode::USAGE;
        }
        $failed = false;
        foreach ($sites as $site) {
            $this->stdout("{$site->name} ({$site->handle})\n", Console::BOLD);
            foreach (Traffic::$plugin->ga4->diagnose($site->id) as $step) {
                $failed = $failed || !$step['ok'];
                $this->stdout('  ' . ($step['ok'] ? '✓' : '✗') . " {$step['label']}", $step['ok'] ? Console::FG_GREEN : Console::FG_RED);
                $this->stdout($step['message'] !== '' ? ": {$step['message']}\n" : "\n");
            }
        }
        return $failed ? ExitCode::UNSPECIFIED_ERROR : ExitCode::OK;
    }
}
