<?php

namespace pixelwerft\traffic\helpers;

/**
 * The AI bots the plugin knows, by the token in their user agent.
 *
 * Three categories:
 * - `training`: collects pages to train models
 * - `search`: builds the index AI answers are based on
 * - `user`: fetches a page right now, because someone asked a chatbot about it
 *
 * `robotsOnly` tokens never show up in a user agent. They exist only in robots.txt, so a site can refuse training
 * without refusing the search engine of the same company (Google-Extended, Applebot-Extended).
 *
 * The list changes over time. Sources are the providers' own documentation pages (checked December 2026). Agents that
 * act in a normal browser without a token of their own (ChatGPT agent, Perplexity Comet) cannot be recognised here.
 */
final class Bots
{
    public const TRAINING = 'training';
    public const SEARCH = 'search';
    public const USER = 'user';
    public const CATEGORIES = [self::TRAINING, self::SEARCH, self::USER];

    /**
     * @var array<string,array{vendor:string,category:string,robotsOnly?:bool}>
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
