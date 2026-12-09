<?php

namespace pixelwerft\traffic\helpers;

/**
 * The 403 rules of a site as configuration for the web server or the CDN in front of Craft.
 *
 * Blocking there also covers pages answered from a static cache or a CDN, which never reach Craft, and costs no PHP.
 * The snippets are built from the saved rules; they have to be copied again after the rules change.
 *
 * /robots.txt always stays open, so a bot can still read what it is asked to do.
 */
final class ServerRules
{
    public const APACHE = 'apache';
    public const NGINX = 'nginx';
    public const CLOUDFLARE = 'cloudflare';
    public const FORMATS = [self::APACHE, self::NGINX, self::CLOUDFLARE];

    /**
     * @param string[] $tokens user agent tokens to block
     * @param string|null $host limit the rule to this host (when several sites share one server), or null
     */
    public static function build(string $format, array $tokens, string $siteHandle, ?string $host = null): string
    {
        if (!$tokens) {
            return '';
        }
        return match ($format) {
            self::APACHE => self::apache($tokens, $siteHandle, $host),
            self::NGINX => self::nginx($tokens, $siteHandle),
            self::CLOUDFLARE => self::cloudflare($tokens, $host),
            default => throw new \InvalidArgumentException("Unknown format $format"),
        };
    }

    /**
     * .htaccess or the virtual host, before Craft's own rewrite rules.
     */
    private static function apache(array $tokens, string $siteHandle, ?string $host): string
    {
        $lines = [
            "# Traffic: AI bots blocked with 403 ($siteHandle)",
            '<IfModule mod_rewrite.c>',
            '    RewriteEngine On',
        ];
        if ($host !== null) {
            $lines[] = '    RewriteCond %{HTTP_HOST} ^' . self::regex($host) . '$ [NC]';
        }
        $lines[] = '    RewriteCond %{REQUEST_URI} !^/robots\.txt$';
        $lines[] = '    RewriteCond %{HTTP_USER_AGENT} (' . self::alternation($tokens) . ') [NC]';
        $lines[] = '    RewriteRule ^ - [F,L]';
        $lines[] = '</IfModule>';
        return implode("\n", $lines) . "\n";
    }

    /**
     * A map in the http block and three lines in the server block of the site. The server block already stands for
     * one host, so no host condition is needed.
     */
    private static function nginx(array $tokens, string $siteHandle): string
    {
        $var = '$traffic_ai_' . preg_replace('/[^a-z0-9_]/', '_', strtolower($siteHandle));
        return implode("\n", [
            "# Traffic: AI bots blocked with 403 ($siteHandle)",
            '# 1. In the http block:',
            "map \$http_user_agent $var {",
            '    default 0;',
            '    "~*(' . self::alternation($tokens) . ')" 1;',
            '}',
            '',
            '# 2. In the server block of the site:',
            "if (\$uri = /robots.txt) { set $var 0; }",
            "if ($var) { return 403; }",
        ]) . "\n";
    }

    /**
     * Expression for a WAF custom rule (Security → WAF → Custom rules → Edit expression), action «Block».
     * `lower() … contains` works on every plan; regular expressions need a paid one.
     */
    private static function cloudflare(array $tokens, ?string $host): string
    {
        $agents = array_map(fn($t) => 'lower(http.user_agent) contains "' . strtolower($t) . '"', $tokens);
        $parts = [];
        if ($host !== null) {
            $parts[] = '(http.host eq "' . strtolower($host) . '")';
        }
        $parts[] = '(http.request.uri.path ne "/robots.txt")';
        $parts[] = "(\n  " . implode("\n  or ", $agents) . "\n)";
        return implode(" and ", $parts) . "\n";
    }

    private static function alternation(array $tokens): string
    {
        // longer tokens first, as in Bots::match()
        usort($tokens, fn($a, $b) => strlen($b) <=> strlen($a));
        return implode('|', array_map([self::class, 'regex'], $tokens));
    }

    private static function regex(string $value): string
    {
        // tokens and hosts only hold letters, digits, dots and hyphens; a hyphen needs no escaping outside a class
        return str_replace('\\-', '-', preg_quote($value));
    }
}
