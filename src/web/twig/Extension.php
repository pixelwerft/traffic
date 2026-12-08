<?php

namespace pixelwerft\traffic\web\twig;

use Craft;
use pixelwerft\traffic\Traffic;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * `{{ trafficAiRobots() }}`: the AI part of robots.txt, for sites that build robots.txt in their own template or with
 * another plugin. Pro only.
 */
class Extension extends AbstractExtension
{
    public function getFunctions(): array
    {
        return [
            new TwigFunction('trafficAiRobots', function(?int $siteId = null): string {
                // part of Pro; in Standard the rules are kept, but not applied
                if (!Traffic::$plugin->isPro()) {
                    return '';
                }
                $siteId ??= Craft::$app->getSites()->getCurrentSite()->id;
                return Traffic::$plugin->rules->aiBlock($siteId);
            }),
        ];
    }
}
