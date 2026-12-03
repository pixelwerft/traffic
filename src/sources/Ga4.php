<?php

namespace pixelwerft\traffic\sources;

use Craft;
use craft\helpers\App;
use craft\helpers\Json;
use pixelwerft\traffic\Traffic;
use yii\base\Component;

/**
 * Google Analytics 4 through the Data API, with a service account.
 *
 * No Google client library: the access token is requested with a JWT signed by the service account's key (RS256 via
 * openssl), and the reports are plain HTTPS calls. Tokens and reports are cached.
 *
 * Setup: create a service account in Google Cloud, enable the «Google Analytics Data API», download its JSON key, and
 * add the service account's email as «Viewer» to the GA4 property. The key goes into a file outside the web root (or
 * into an environment variable as JSON), the property ID per site into the settings.
 */
class Ga4 extends Component implements SourceInterface
{
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const API = 'https://analyticsdata.googleapis.com/v1beta/properties/';
    private const SCOPE = 'https://www.googleapis.com/auth/analytics.readonly';

    /** The last error, for the diagnosis and the notes on the pages. */
    public ?string $lastError = null;

    public function name(): string
    {
        return 'Google Analytics 4';
    }

    public function propertyId(int $siteId): ?string
    {
        $site = Craft::$app->getSites()->getSiteById($siteId);
        if (!$site) {
            return null;
        }
        $value = Traffic::$plugin->getSettings()->ga4PropertyIds[$site->handle] ?? '';
        $value = trim((string)App::parseEnv($value));
        // «properties/123» and «123» both work
        $value = preg_replace('/^properties\//', '', $value);
        return $value !== '' && ctype_digit($value) ? $value : null;
    }

    public function isConfigured(int $siteId): bool
    {
        return $this->propertyId($siteId) !== null && $this->credentials() !== null;
    }

    public function report(int $siteId, array $metrics, array $dimensions, string $from, string $to, array $filters = [], ?array $orderBy = null, int $limit = 100): ?array
    {
        $property = $this->propertyId($siteId);
        if ($property === null) {
            return null;
        }
        $body = [
            'dateRanges' => [['startDate' => $from, 'endDate' => $to]],
            'metrics' => array_map(fn($m) => ['name' => $m], $metrics),
            'limit' => $limit,
        ];
        if ($dimensions) {
            $body['dimensions'] = array_map(fn($d) => ['name' => $d], $dimensions);
        }
        if ($filters) {
            $body['dimensionFilter'] = $this->filterExpression($filters);
        }
        if ($orderBy) {
            $isMetric = in_array($orderBy['field'], $metrics, true);
            $body['orderBys'] = [[
                $isMetric ? 'metric' : 'dimension' => [$isMetric ? 'metricName' : 'dimensionName' => $orderBy['field']],
                'desc' => $orderBy['desc'],
            ]];
        }
        $data = $this->call($property, 'runReport', $body, Traffic::$plugin->getSettings()->cacheDuration);
        return $data === null ? null : $this->rows($data, $dimensions, $metrics);
    }

    public function realtime(int $siteId, array $metrics, array $dimensions, int $limit = 20): ?array
    {
        $property = $this->propertyId($siteId);
        if ($property === null) {
            return null;
        }
        $body = [
            'metrics' => array_map(fn($m) => ['name' => $m], $metrics),
            'limit' => $limit,
        ];
        if ($dimensions) {
            $body['dimensions'] = array_map(fn($d) => ['name' => $d], $dimensions);
        }
        $data = $this->call($property, 'runRealtimeReport', $body, 60);
        return $data === null ? null : $this->rows($data, $dimensions, $metrics);
    }

    public function diagnose(int $siteId): array
    {
        $steps = [];
        $credentials = $this->credentials();
        $steps[] = [
            'label' => Traffic::t('Service account key'),
            'ok' => $credentials !== null,
            'message' => $credentials !== null ? $credentials['client_email'] : ($this->lastError ?? ''),
        ];
        $property = $this->propertyId($siteId);
        $steps[] = [
            'label' => Traffic::t('GA4 property ID'),
            'ok' => $property !== null,
            'message' => $property ?? Traffic::t('Not set for this site, or not a number.'),
        ];
        if ($credentials === null || $property === null) {
            return $steps;
        }
        $token = $this->token(true);
        $steps[] = [
            'label' => Traffic::t('Access token from Google'),
            'ok' => $token !== null,
            'message' => $token !== null ? Traffic::t('Received.') : ($this->lastError ?? ''),
        ];
        if ($token === null) {
            return $steps;
        }
        $data = $this->call($property, 'runReport', [
            'dateRanges' => [['startDate' => '7daysAgo', 'endDate' => 'today']],
            'metrics' => [['name' => 'activeUsers']],
        ], 0);
        $steps[] = [
            'label' => Traffic::t('Report from the property'),
            'ok' => $data !== null,
            'message' => $data !== null
                ? Traffic::t('{n} active users in the last 7 days.', ['n' => (int)($data['rows'][0]['metricValues'][0]['value'] ?? 0)])
                : ($this->lastError ?? ''),
        ];
        return $steps;
    }

    // Internals
    // -------------------------------------------------------------------------

    /**
     * The service account key: a path to the JSON file, or the JSON itself (both may come from an environment
     * variable).
     *
     * @return array{client_email:string,private_key:string}|null
     */
    public function credentials(): ?array
    {
        $value = trim((string)App::parseEnv(Traffic::$plugin->getSettings()->ga4Credentials));
        if ($value === '' || str_starts_with($value, '$')) {
            $this->lastError = Traffic::t('No service account key set.');
            return null;
        }
        if (!str_starts_with($value, '{')) {
            $path = Craft::getAlias($value);
            if (!is_file($path) || !is_readable($path)) {
                $this->lastError = Traffic::t('The key file {path} cannot be read.', ['path' => $value]);
                return null;
            }
            $value = (string)file_get_contents($path);
        }
        try {
            $json = Json::decode($value);
        } catch (\Throwable) {
            $json = null;
        }
        if (!is_array($json) || empty($json['client_email']) || empty($json['private_key'])) {
            $this->lastError = Traffic::t('The key is not the JSON key of a service account.');
            return null;
        }
        return ['client_email' => $json['client_email'], 'private_key' => $json['private_key']];
    }

    private function token(bool $fresh = false): ?string
    {
        $credentials = $this->credentials();
        if ($credentials === null) {
            return null;
        }
        $cache = Craft::$app->getCache();
        $key = 'traffic:ga4-token:' . md5($credentials['client_email']);
        if (!$fresh && is_string($token = $cache->get($key))) {
            return $token;
        }
        // after a failure, wait two minutes before asking Google again (a dashboard asks for several widgets at once)
        if (!$fresh && is_string($failed = $cache->get($key . ':failed'))) {
            $this->lastError = $failed;
            return null;
        }

        $now = time();
        $segments = [
            $this->base64url(Json::encode(['alg' => 'RS256', 'typ' => 'JWT'])),
            $this->base64url(Json::encode([
                'iss' => $credentials['client_email'],
                'scope' => self::SCOPE,
                'aud' => self::TOKEN_URL,
                'iat' => $now,
                'exp' => $now + 3600,
            ])),
        ];
        $signature = '';
        if (!openssl_sign(implode('.', $segments), $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256)) {
            $this->lastError = Traffic::t('The private key of the service account cannot be used.');
            return null;
        }
        $segments[] = $this->base64url($signature);

        try {
            $response = Craft::createGuzzleClient(['timeout' => 10])->post(self::TOKEN_URL, [
                'form_params' => [
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion' => implode('.', $segments),
                ],
            ]);
            $data = Json::decode((string)$response->getBody());
        } catch (\Throwable $e) {
            $this->lastError = $this->errorOf($e);
            Craft::warning('GA4 token: ' . $this->lastError, __METHOD__);
            $cache->set($key . ':failed', $this->lastError, 120);
            return null;
        }
        $token = $data['access_token'] ?? null;
        if (!is_string($token)) {
            $this->lastError = Traffic::t('Google sent no access token.');
            return null;
        }
        $cache->set($key, $token, max(60, (int)($data['expires_in'] ?? 3600) - 300));
        $cache->delete($key . ':failed');
        return $token;
    }

    private function call(string $property, string $method, array $body, int $cacheFor): ?array
    {
        $cache = Craft::$app->getCache();
        $key = 'traffic:ga4:' . md5($property . $method . Json::encode($body));
        if ($cacheFor > 0 && is_array($cached = $cache->get($key))) {
            return $cached;
        }
        $token = $this->token();
        if ($token === null) {
            return null;
        }
        try {
            $response = Craft::createGuzzleClient(['timeout' => 15])->post(self::API . $property . ':' . $method, [
                'headers' => ['Authorization' => 'Bearer ' . $token],
                'json' => $body,
            ]);
            $data = Json::decode((string)$response->getBody());
        } catch (\Throwable $e) {
            $this->lastError = $this->errorOf($e);
            Craft::warning("GA4 $method: " . $this->lastError, __METHOD__);
            return null;
        }
        if ($cacheFor > 0) {
            $cache->set($key, $data, $cacheFor);
        }
        return $data;
    }

    /**
     * @param array{dimension:string,match:string,value:string}[] $filters
     */
    private function filterExpression(array $filters): array
    {
        $expressions = [];
        foreach ($filters as $filter) {
            $expressions[] = ['filter' => [
                'fieldName' => $filter['dimension'],
                'stringFilter' => [
                    'matchType' => match ($filter['match']) {
                        'contains' => 'CONTAINS',
                        'regex' => 'FULL_REGEXP',
                        'begins' => 'BEGINS_WITH',
                        default => 'EXACT',
                    },
                    'value' => $filter['value'],
                    'caseSensitive' => false,
                ],
            ]];
        }
        return count($expressions) === 1 ? $expressions[0] : ['andGroup' => ['expressions' => $expressions]];
    }

    private function rows(array $data, array $dimensions, array $metrics): array
    {
        $rows = [];
        foreach ($data['rows'] ?? [] as $row) {
            $out = [];
            foreach ($dimensions as $i => $name) {
                $out[$name] = $row['dimensionValues'][$i]['value'] ?? '';
            }
            foreach ($metrics as $i => $name) {
                $value = $row['metricValues'][$i]['value'] ?? 0;
                $out[$name] = is_numeric($value) ? $value + 0 : $value;
            }
            $rows[] = $out;
        }
        return $rows;
    }

    private function errorOf(\Throwable $e): string
    {
        if ($e instanceof \GuzzleHttp\Exception\RequestException && $e->getResponse()) {
            $body = (string)$e->getResponse()->getBody();
            try {
                $json = Json::decode($body);
                $message = $json['error']['message'] ?? $json['error_description'] ?? null;
                if ($message) {
                    return $e->getResponse()->getStatusCode() . ': ' . $message;
                }
            } catch (\Throwable) {
            }
            return $e->getResponse()->getStatusCode() . ': ' . mb_substr($body, 0, 200);
        }
        return $e->getMessage();
    }

    private function base64url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
