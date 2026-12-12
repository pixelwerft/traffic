<?php

namespace pixelwerft\traffic\helpers;

/**
 * The 403 rules of a site as configuration for the web server or the CDN in front of Craft.
 *
 * Blocking there also covers pages answered from a static cache or a CDN, which never reach Craft, and costs no PHP.
 * The snippets are built from the saved rules; they have to be copied again after the rules change.
 *
 * /robots.txt always stays open, so a bot can still read what it is asked to do. Exceptions stay open too: a request
 * with one of the keys in the `X-Traffic-Key` header or the `traffic_key` URL parameter, or from one of the listed IP
 * addresses or ranges.
 */
final class ServerRules
{
    public const APACHE = 'apache';
    public const NGINX = 'nginx';
    public const CLOUDFLARE = 'cloudflare';
    public const FORMATS = [self::APACHE, self::NGINX, self::CLOUDFLARE];

    /**
     * Header line of the Apache and Nginx snippets. It names the site and the state of its rules, so the plugin can
     * tell whether a copy in .htaccess is out of date.
     */
    public const HEADER_PATTERN = '/^# Traffic: AI bots blocked with 403 \(([^,)]+)(?:, rules ([0-9a-f]{8}))?\)\s*$/m';

    /**
     * Short hash of what the snippets block: the tokens, the host condition and the exceptions. Changes whenever the
     * 403 rules or the exceptions do. (Without exceptions it is the same as before they existed.)
     *
     * @param string[] $tokens
     * @param string[] $keys
     * @param string[] $ips
     */
    public static function fingerprint(array $tokens, ?string $host, array $keys = [], array $ips = []): string
    {
        sort($tokens);
        $source = implode(',', $tokens) . '|' . $host;
        if ($keys || $ips) {
            sort($keys);
            sort($ips);
            $source .= '|' . implode(',', $keys) . '|' . implode(',', $ips);
        }
        return substr(sha1($source), 0, 8);
    }

    /**
     * Name for the Cloudflare rule: expressions cannot hold comments, so the state goes into the name.
     */
    public static function ruleName(string $siteHandle, string $fingerprint): string
    {
        return "Traffic AI bots $siteHandle $fingerprint";
    }

    /**
     * @param string[] $tokens user agent tokens to block
     * @param string|null $host limit the rule to this host (when several sites share one server), or null
     * @param string[] $keys secret keys that let a request through (header X-Traffic-Key or URL parameter traffic_key)
     * @param string[] $ips IP addresses or ranges that are let through
     */
    public static function build(string $format, array $tokens, string $siteHandle, ?string $host = null, array $keys = [], array $ips = []): string
    {
        if (!$tokens) {
            return '';
        }
        $header = sprintf('# Traffic: AI bots blocked with 403 (%s, rules %s)', $siteHandle, self::fingerprint($tokens, $host, $keys, $ips));
        return match ($format) {
            self::APACHE => self::apache($tokens, $header, $host, $keys, $ips),
            self::NGINX => self::nginx($tokens, $header, $siteHandle, $keys, $ips),
            self::CLOUDFLARE => self::cloudflare($tokens, $host, $keys, $ips),
            default => throw new \InvalidArgumentException("Unknown format $format"),
        };
    }

    /**
     * .htaccess or the virtual host, before Craft's own rewrite rules.
     */
    private static function apache(array $tokens, string $header, ?string $host, array $keys, array $ips): string
    {
        $lines = [
            $header,
            '<IfModule mod_rewrite.c>',
            '    RewriteEngine On',
        ];
        if ($host !== null) {
            $lines[] = '    RewriteCond %{HTTP_HOST} ^' . self::regex($host) . '$ [NC]';
        }
        $lines[] = '    RewriteCond %{REQUEST_URI} !^/robots\.txt$';
        if ($keys) {
            $lines[] = '    RewriteCond %{HTTP:X-Traffic-Key} !^(' . implode('|', $keys) . ')$';
            $lines[] = '    RewriteCond %{QUERY_STRING} !(^|&)traffic_key=(' . implode('|', $keys) . ')(&|$)';
        }
        foreach ($ips as $ip) {
            $lines[] = '    RewriteCond expr "! -R \'' . $ip . '\'"';
        }
        $lines[] = '    RewriteCond %{HTTP_USER_AGENT} (' . self::alternation($tokens) . ') [NC]';
        $lines[] = '    RewriteRule ^ - [F,L]';
        $lines[] = '</IfModule>';
        return implode("\n", $lines) . "\n";
    }

    /**
     * A map (and a geo block for exceptions by IP) in the http block, a few lines in the server block of the site. The
     * server block already stands for one host, so no host condition is needed.
     */
    private static function nginx(array $tokens, string $header, string $siteHandle, array $keys, array $ips): string
    {
        $var = '$traffic_ai_' . preg_replace('/[^a-z0-9_]/', '_', strtolower($siteHandle));
        $lines = [
            $header,
            '# 1. In the http block:',
            "map \$http_user_agent $var {",
            '    default 0;',
            '    "~*(' . self::alternation($tokens) . ')" 1;',
            '}',
        ];
        if ($ips) {
            $lines[] = "geo {$var}_allow {";
            $lines[] = '    default 0;';
            foreach ($ips as $ip) {
                $lines[] = "    $ip 1;";
            }
            $lines[] = '}';
        }
        $lines[] = '';
        $lines[] = '# 2. In the server block of the site:';
        $lines[] = "if (\$uri = /robots.txt) { set $var 0; }";
        foreach ($keys as $key) {
            $lines[] = "if (\$http_x_traffic_key = \"$key\") { set $var 0; }";
            $lines[] = "if (\$arg_traffic_key = \"$key\") { set $var 0; }";
        }
        if ($ips) {
            $lines[] = "if ({$var}_allow) { set $var 0; }";
        }
        $lines[] = "if ($var) { return 403; }";
        return implode("\n", $lines) . "\n";
    }

    /**
     * Expression for a WAF custom rule (Security → WAF → Custom rules → Edit expression), action «Block».
     * `lower() … contains` works on every plan; regular expressions need a paid one.
     */
    private static function cloudflare(array $tokens, ?string $host, array $keys, array $ips): string
    {
        $agents = array_map(fn($t) => 'lower(http.user_agent) contains "' . strtolower($t) . '"', $tokens);
        $parts = [];
        if ($host !== null) {
            $parts[] = '(http.host eq "' . strtolower($host) . '")';
        }
        $parts[] = '(http.request.uri.path ne "/robots.txt")';
        if ($keys) {
            $parts[] = '(not any(http.request.headers["x-traffic-key"][*] in {' . implode(' ', array_map(fn($k) => '"' . $k . '"', $keys)) . '}))';
            // `contains` on the query works on every plan; a key is 40 random hex digits, so a substring is safe enough
            foreach ($keys as $key) {
                $parts[] = '(not http.request.uri.query contains "traffic_key=' . $key . '")';
            }
        }
        if ($ips) {
            $parts[] = '(not ip.src in {' . implode(' ', $ips) . '})';
        }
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
