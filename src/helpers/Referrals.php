<?php

namespace pixelwerft\traffic\helpers;

/**
 * Visits referred by an AI service: the Referer header points to the service, or the link carries its name in
 * `utm_source` (ChatGPT adds `utm_source=chatgpt.com` to the links in its answers).
 */
final class Referrals
{
    /**
     * @var array<string,string> host => name of the service
     */
    public const HOSTS = [
        'chatgpt.com' => 'ChatGPT',
        'chat.openai.com' => 'ChatGPT',
        'perplexity.ai' => 'Perplexity',
        'claude.ai' => 'Claude',
        'gemini.google.com' => 'Gemini',
        'copilot.microsoft.com' => 'Copilot',
        'chat.mistral.ai' => 'Mistral',
        'chat.deepseek.com' => 'DeepSeek',
        'meta.ai' => 'Meta AI',
        'grok.com' => 'Grok',
        'poe.com' => 'Poe',
    ];

    /**
     * The service a visit came from, or null.
     */
    public static function match(?string $referer, ?string $utmSource): ?string
    {
        if ($referer) {
            $host = parse_url($referer, PHP_URL_HOST);
            if (is_string($host) && ($name = self::byHost($host)) !== null) {
                return $name;
            }
        }
        if ($utmSource) {
            $source = strtolower(trim($utmSource));
            if (($name = self::byHost($source)) !== null) {
                return $name;
            }
            foreach (self::HOSTS as $name) {
                if ($source === strtolower($name)) {
                    return $name;
                }
            }
        }
        return null;
    }

    /**
     * Matches the host itself and its subdomains (www.perplexity.ai).
     */
    public static function byHost(string $host): ?string
    {
        $host = strtolower($host);
        foreach (self::HOSTS as $known => $name) {
            if ($host === $known || str_ends_with($host, '.' . $known)) {
                return $name;
            }
        }
        return null;
    }
}
