<?php

namespace pixelwerft\traffic\helpers;

use Craft;
use DateTime;
use DateTimeZone;

/**
 * The request log: one line per request of a recognised bot or scraper tool, with time, IP address, page, answer and
 * user agent. Off by default; people visiting the site are never logged.
 *
 * One file per day in storage/logs (`traffic-bots-2026-12-12.log`), next to Craft's own logs, so it can be read,
 * shipped and rotated like them. Files older than the retention are deleted (once a day while logging, and on
 * Craft's garbage collection).
 *
 * A line: `2026-12-12T04:13:22-08:00 de 203.0.113.7 curl mark /pages/about {"ua":"curl/8.5.0"}` – the JSON at the
 * end holds the user agent and, if one applied, the name of the exception.
 */
final class RequestLog
{
    private const PREFIX = 'traffic-bots-';
    private const CACHE_CLEANUP = 'traffic:request-log-cleanup';
    private const LINE = '/^(\S+) (\S+) (\S+) (\S+) (\S+) (\S+) (\{.*\})$/';

    /**
     * @param array{site:string,ip:string,bot:string,answer:string,path:string,ua:string,exception?:?string} $entry
     */
    public static function write(array $entry, int $days): void
    {
        try {
            $now = new DateTime('now', self::timeZone());
            $extra = ['ua' => mb_substr($entry['ua'], 0, 500)];
            if (!empty($entry['exception'])) {
                $extra['exception'] = $entry['exception'];
            }
            $line = implode(' ', [
                $now->format(DATE_ATOM),
                self::token($entry['site']),
                self::token($entry['ip']),
                self::token($entry['bot']),
                self::token($entry['answer']),
                self::token($entry['path']),
                json_encode($extra, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            ]) . "\n";
            $dir = self::dir();
            if (!is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
            file_put_contents($dir . DIRECTORY_SEPARATOR . self::PREFIX . $now->format('Y-m-d') . '.log', $line, FILE_APPEND | LOCK_EX);

            $cache = Craft::$app->getCache();
            if ($cache->get(self::CACHE_CLEANUP) !== $now->format('Y-m-d')) {
                $cache->set(self::CACHE_CLEANUP, $now->format('Y-m-d'), 86400);
                self::cleanup($days);
            }
        } catch (\Throwable $e) {
            Craft::warning('Could not write the request log: ' . $e->getMessage(), __METHOD__);
        }
    }

    /**
     * The newest lines of a bot, optionally of one site, from today back to `$from`.
     *
     * @return array<int,array{time:DateTime,site:string,ip:string,bot:string,answer:string,path:string,ua:string,exception:?string}>
     */
    public static function read(string $bot, ?string $siteHandle, string $from, int $limit = 100, ?string $to = null, ?string $search = null): array
    {
        $rows = [];
        $tz = self::timeZone();
        $day = new DateTime($to ?? 'now', $tz);
        $stop = new DateTime($from, $tz);
        while ($day->format('Y-m-d') >= $stop->format('Y-m-d') && count($rows) < $limit) {
            $file = self::dir() . DIRECTORY_SEPARATOR . self::PREFIX . $day->format('Y-m-d') . '.log';
            if (is_file($file)) {
                foreach (array_reverse(file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) as $line) {
                    if (!preg_match(self::LINE, $line, $m) || $m[4] !== self::token($bot)) {
                        continue;
                    }
                    if ($siteHandle !== null && $m[2] !== $siteHandle) {
                        continue;
                    }
                    if ($search !== null && $search !== '' && mb_stripos($m[3] . ' ' . $m[6] . ' ' . $m[7], $search) === false) {
                        continue;
                    }
                    $extra = json_decode($m[7], true) ?: [];
                    $rows[] = [
                        'time' => (new DateTime($m[1]))->setTimezone($tz),
                        'site' => $m[2],
                        'ip' => $m[3],
                        'bot' => $m[4],
                        'answer' => $m[5],
                        'path' => $m[6],
                        'ua' => (string)($extra['ua'] ?? ''),
                        'exception' => $extra['exception'] ?? null,
                    ];
                    if (count($rows) >= $limit) {
                        break;
                    }
                }
            }
            $day->modify('-1 day');
        }
        return $rows;
    }

    /**
     * Deletes the files older than `$days` days.
     */
    public static function cleanup(int $days): void
    {
        $limit = (new DateTime('now', self::timeZone()))->modify('-' . max(1, $days) . ' days')->format('Y-m-d');
        foreach (glob(self::dir() . DIRECTORY_SEPARATOR . self::PREFIX . '*.log') ?: [] as $file) {
            if (preg_match('/' . self::PREFIX . '(\d{4}-\d{2}-\d{2})\.log$/', $file, $m) && $m[1] < $limit) {
                @unlink($file);
            }
        }
    }

    private static function dir(): string
    {
        return Craft::$app->getPath()->getLogPath();
    }

    private static function timeZone(): DateTimeZone
    {
        return new DateTimeZone(Craft::$app->getTimeZone());
    }

    /** A field without spaces; empty becomes `-`. */
    private static function token(string $value): string
    {
        $value = preg_replace('/\s+/', '_', trim($value));
        return $value === '' ? '-' : $value;
    }
}
