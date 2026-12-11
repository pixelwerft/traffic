<?php

namespace pixelwerft\traffic\helpers;

use pixelwerft\traffic\Traffic;

/**
 * The AI bots the plugin knows, by the token in their user agent.
 *
 * Four categories:
 * - `training`: collects pages to train models
 * - `search`: builds the index AI answers are based on
 * - `user`: fetches a page right now, because someone asked a chatbot about it
 * - `scraper`: a general tool or library for automated requests (curl, Python, Scrapy, headless browsers). Says nothing
 *   about who uses it or what for – own scripts, monitoring or cache warmers show up here too.
 *
 * `robotsOnly` tokens never show up in a user agent. They exist only in robots.txt, so a site can refuse training
 * without refusing the search engine of the same company (Google-Extended, Applebot-Extended).
 *
 * `noRobots` tokens are tools that do not read robots.txt; they can only be blocked with a 403.
 *
 * The list changes over time. Sources are the providers' own documentation pages (checked December 2026). Agents that
 * act in a normal browser without a token of their own (ChatGPT agent, Perplexity Comet) cannot be recognised here.
 */
final class Bots
{
    public const TRAINING = 'training';
    public const SEARCH = 'search';
    public const USER = 'user';
    public const SCRAPER = 'scraper';
    public const CATEGORIES = [self::TRAINING, self::SEARCH, self::USER, self::SCRAPER];
    /** The categories of AI services, without the general scraper tools. */
    public const AI_CATEGORIES = [self::TRAINING, self::SEARCH, self::USER];

    /**
     * Names of the categories, translated.
     *
     * @return array<string,string>
     */
    public static function labels(): array
    {
        return [
            self::TRAINING => Traffic::t('Training'),
            self::SEARCH => Traffic::t('AI search'),
            self::USER => Traffic::t('Live fetch'),
            self::SCRAPER => Traffic::t('Scraper tools'),
        ];
    }

    /**
     * What a category means, for the hover text wherever a category is shown.
     *
     * @return array<string,string>
     */
    public static function descriptions(): array
    {
        return [
            self::TRAINING => Traffic::t('Automated. Collects pages to train AI models. The content goes into future versions of the model, the site gets no visitors in return. For example GPTBot, ClaudeBot, CCBot.'),
            self::SEARCH => Traffic::t('Automated. Builds the index that AI answers are based on (ChatGPT search, Perplexity, Claude). Blocking it keeps the site out of those answers and their links. For example OAI-SearchBot, PerplexityBot.'),
            self::USER => Traffic::t('Triggered by a person. Fetches a page right now because someone asked a chatbot about it or gave it the link. Comes one page at a time, when people ask. For example ChatGPT-User, Claude-User.'),
            self::SCRAPER => Traffic::t('Automated, purpose unknown. A general tool for automated requests instead of a named bot – often used to copy content or data in bulk, but also by your own scripts, monitoring or cache warmers. Does not read robots.txt. For example python-requests, Scrapy, curl, Headless Chrome.'),
        ];
    }

    /**
     * @var array<string,array{vendor:string,category:string,robotsOnly?:bool,noRobots?:bool}>
     */
    public const LIST = [
        // training
        'GPTBot' => ['vendor' => 'OpenAI', 'category' => self::TRAINING],
        'ClaudeBot' => ['vendor' => 'Anthropic', 'category' => self::TRAINING],
        // older names of Anthropic's crawler, no longer in its documentation but still found in many robots.txt files
        'anthropic-ai' => ['vendor' => 'Anthropic', 'category' => self::TRAINING, 'robotsOnly' => true],
        'Claude-Web' => ['vendor' => 'Anthropic', 'category' => self::TRAINING, 'robotsOnly' => true],
        'CCBot' => ['vendor' => 'Common Crawl', 'category' => self::TRAINING],
        'Google-Extended' => ['vendor' => 'Google', 'category' => self::TRAINING, 'robotsOnly' => true],
        'Applebot-Extended' => ['vendor' => 'Apple', 'category' => self::TRAINING, 'robotsOnly' => true],
        'Bytespider' => ['vendor' => 'ByteDance', 'category' => self::TRAINING],
        // also indexes, but trains Meta's models first of all
        'Meta-ExternalAgent' => ['vendor' => 'Meta', 'category' => self::TRAINING],
        'Amazonbot' => ['vendor' => 'Amazon', 'category' => self::TRAINING],
        'MistralAI-Training' => ['vendor' => 'Mistral', 'category' => self::TRAINING],
        'AI2Bot' => ['vendor' => 'Allen Institute for AI', 'category' => self::TRAINING],
        // AI search
        'OAI-SearchBot' => ['vendor' => 'OpenAI', 'category' => self::SEARCH],
        'Claude-SearchBot' => ['vendor' => 'Anthropic', 'category' => self::SEARCH],
        'PerplexityBot' => ['vendor' => 'Perplexity', 'category' => self::SEARCH],
        'MistralAI-Index' => ['vendor' => 'Mistral', 'category' => self::SEARCH],
        'Meta-WebIndexer' => ['vendor' => 'Meta', 'category' => self::SEARCH],
        'Amzn-SearchBot' => ['vendor' => 'Amazon', 'category' => self::SEARCH],
        'YouBot' => ['vendor' => 'You.com', 'category' => self::SEARCH],
        'Diffbot' => ['vendor' => 'Diffbot', 'category' => self::SEARCH],
        // live fetch for a user
        'ChatGPT-User' => ['vendor' => 'OpenAI', 'category' => self::USER],
        'Claude-User' => ['vendor' => 'Anthropic', 'category' => self::USER],
        'Claude-Agent' => ['vendor' => 'Anthropic', 'category' => self::USER],
        'Perplexity-User' => ['vendor' => 'Perplexity', 'category' => self::USER],
        'MistralAI-User' => ['vendor' => 'Mistral', 'category' => self::USER],
        'Meta-ExternalFetcher' => ['vendor' => 'Meta', 'category' => self::USER],
        'Google-Agent' => ['vendor' => 'Google', 'category' => self::USER],
        'Google-GeminiNotebook' => ['vendor' => 'Google', 'category' => self::USER],
        'Amzn-User' => ['vendor' => 'Amazon', 'category' => self::USER],
        'DuckAssistBot' => ['vendor' => 'DuckDuckGo', 'category' => self::USER],
        // general scraper tools: the default user agent of a library or a headless browser
        'python-requests' => ['vendor' => 'Python requests', 'category' => self::SCRAPER, 'noRobots' => true],
        'Python-urllib' => ['vendor' => 'Python urllib', 'category' => self::SCRAPER, 'noRobots' => true],
        'python-httpx' => ['vendor' => 'Python HTTPX', 'category' => self::SCRAPER, 'noRobots' => true],
        'aiohttp' => ['vendor' => 'Python aiohttp', 'category' => self::SCRAPER, 'noRobots' => true],
        'Scrapy' => ['vendor' => 'Scrapy (Python)', 'category' => self::SCRAPER, 'noRobots' => true],
        'curl' => ['vendor' => 'curl', 'category' => self::SCRAPER, 'noRobots' => true],
        'Wget' => ['vendor' => 'GNU Wget', 'category' => self::SCRAPER, 'noRobots' => true],
        'Go-http-client' => ['vendor' => 'Go', 'category' => self::SCRAPER, 'noRobots' => true],
        'colly' => ['vendor' => 'Colly (Go)', 'category' => self::SCRAPER, 'noRobots' => true],
        'okhttp' => ['vendor' => 'OkHttp (Java, Kotlin)', 'category' => self::SCRAPER, 'noRobots' => true],
        'Apache-HttpClient' => ['vendor' => 'Apache HttpClient (Java)', 'category' => self::SCRAPER, 'noRobots' => true],
        'node-fetch' => ['vendor' => 'node-fetch (Node.js)', 'category' => self::SCRAPER, 'noRobots' => true],
        'axios' => ['vendor' => 'axios (Node.js)', 'category' => self::SCRAPER, 'noRobots' => true],
        'undici' => ['vendor' => 'undici (Node.js)', 'category' => self::SCRAPER, 'noRobots' => true],
        'GuzzleHttp' => ['vendor' => 'Guzzle (PHP)', 'category' => self::SCRAPER, 'noRobots' => true],
        'libwww-perl' => ['vendor' => 'libwww-perl', 'category' => self::SCRAPER, 'noRobots' => true],
        'HTTrack' => ['vendor' => 'HTTrack', 'category' => self::SCRAPER, 'noRobots' => true],
        'HeadlessChrome' => ['vendor' => 'Headless Chrome', 'category' => self::SCRAPER, 'noRobots' => true],
        'PhantomJS' => ['vendor' => 'PhantomJS', 'category' => self::SCRAPER, 'noRobots' => true],
    ];

    private static ?string $pattern = null;

    /**
     * The bot a user agent belongs to, or null. One regular expression for all of them, built once per request.
     */
    public static function match(?string $userAgent): ?string
    {
        if ($userAgent === null || $userAgent === '') {
            return null;
        }
        if (self::$pattern === null) {
            $tokens = [];
            foreach (self::LIST as $token => $bot) {
                if (empty($bot['robotsOnly'])) {
                    $tokens[] = preg_quote($token, '/');
                }
            }
            // longer tokens first, so no token wins over a longer one that contains it
            usort($tokens, fn($a, $b) => strlen($b) <=> strlen($a));
            self::$pattern = '/(' . implode('|', $tokens) . ')/i';
        }
        if (!preg_match(self::$pattern, $userAgent, $m)) {
            return null;
        }
        foreach (self::LIST as $token => $bot) {
            if (strcasecmp($token, $m[1]) === 0) {
                return $token;
            }
        }
        return null;
    }

    public static function category(string $token): ?string
    {
        return self::LIST[$token]['category'] ?? null;
    }

    /**
     * @return array<string,array{vendor:string,category:string,robotsOnly?:bool}>
     */
    public static function inCategory(string $category): array
    {
        return array_filter(self::LIST, fn($bot) => $bot['category'] === $category);
    }
}
