<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

function base64url_encode(string $value): string
{
    return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
}

function service_account(): array
{
    $config = analytics_config();
    $path = (string) ($config['service_account_file'] ?? '');

    if ($path === '' || !is_file($path)) {
        throw new RuntimeException('Arquivo da service account não encontrado.');
    }

    $credentials = json_decode((string) file_get_contents($path), true);
    if (
        !is_array($credentials)
        || empty($credentials['client_email'])
        || empty($credentials['private_key'])
    ) {
        throw new RuntimeException('Credenciais da service account inválidas.');
    }

    return $credentials;
}

function google_access_token(): string
{
    $credentials = service_account();
    $cacheKey = substr(hash('sha256', (string) $credentials['client_email']), 0, 16);
    $cacheFile = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
        . DIRECTORY_SEPARATOR
        . 'aevin-ga-token-' . $cacheKey . '.json';

    if (is_file($cacheFile)) {
        $cached = json_decode((string) file_get_contents($cacheFile), true);
        if (
            is_array($cached)
            && !empty($cached['access_token'])
            && (int) ($cached['expires_at'] ?? 0) > time() + 60
        ) {
            return (string) $cached['access_token'];
        }
    }

    $now = time();
    $header = base64url_encode(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
    $claims = base64url_encode(json_encode([
        'iss' => $credentials['client_email'],
        'scope' => 'https://www.googleapis.com/auth/analytics.readonly',
        'aud' => 'https://oauth2.googleapis.com/token',
        'iat' => $now,
        'exp' => $now + 3600,
    ]));
    $unsigned = $header . '.' . $claims;

    if (!openssl_sign($unsigned, $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256)) {
        throw new RuntimeException('Não foi possível assinar a autenticação do Google.');
    }

    $assertion = $unsigned . '.' . base64url_encode($signature);
    $response = http_request(
        'https://oauth2.googleapis.com/token',
        [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $assertion,
        ],
        ['Content-Type: application/x-www-form-urlencoded'],
        true
    );

    if (empty($response['access_token'])) {
        throw new RuntimeException('O Google não retornou um token de acesso.');
    }

    file_put_contents($cacheFile, json_encode([
        'access_token' => $response['access_token'],
        'expires_at' => $now + (int) ($response['expires_in'] ?? 3600),
    ]), LOCK_EX);

    return (string) $response['access_token'];
}

function http_request(
    string $url,
    array $payload,
    array $headers = [],
    bool $formEncoded = false
): array {
    $ch = curl_init($url);
    $body = $formEncoded ? http_build_query($payload) : json_encode($payload);

    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => $headers,
    ]);

    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($raw === false || $error !== '') {
        throw new RuntimeException('Falha de comunicação com o Google: ' . $error);
    }

    $decoded = json_decode((string) $raw, true);
    if ($status < 200 || $status >= 300) {
        $message = $decoded['error']['message'] ?? 'erro HTTP ' . $status;
        throw new RuntimeException('Google Analytics Data API: ' . $message);
    }

    if (!is_array($decoded)) {
        throw new RuntimeException('Resposta inválida da API do Google Analytics.');
    }

    return $decoded;
}

function ga_report(
    array $dimensions,
    array $metrics,
    string $startDate,
    string $endDate = 'today',
    ?array $dimensionFilter = null,
    array $orderBys = [],
    int $limit = 100
): array {
    $config = analytics_config();
    $propertyId = preg_replace('/\D+/', '', (string) ($config['property_id'] ?? ''));
    if ($propertyId === '') {
        throw new RuntimeException('Property ID numérico não configurado.');
    }

    $payload = [
        'dateRanges' => [['startDate' => $startDate, 'endDate' => $endDate]],
        'dimensions' => array_map(fn ($name) => ['name' => $name], $dimensions),
        'metrics' => array_map(fn ($name) => ['name' => $name], $metrics),
        'limit' => (string) max(1, min($limit, 10000)),
        'keepEmptyRows' => false,
        'metricAggregations' => ['TOTAL'],
    ];

    if ($dimensionFilter !== null) {
        $payload['dimensionFilter'] = $dimensionFilter;
    }
    if ($orderBys !== []) {
        $payload['orderBys'] = $orderBys;
    }

    return http_request(
        'https://analyticsdata.googleapis.com/v1beta/properties/'
            . $propertyId . ':runReport',
        $payload,
        [
            'Authorization: Bearer ' . google_access_token(),
            'Content-Type: application/json',
        ]
    );
}

function ga_rows(array $report): array
{
    $dimensionHeaders = array_column($report['dimensionHeaders'] ?? [], 'name');
    $metricHeaders = array_column($report['metricHeaders'] ?? [], 'name');
    $rows = [];

    foreach ($report['rows'] ?? [] as $row) {
        $item = [];
        foreach ($dimensionHeaders as $index => $name) {
            $item[$name] = $row['dimensionValues'][$index]['value'] ?? '';
        }
        foreach ($metricHeaders as $index => $name) {
            $item[$name] = $row['metricValues'][$index]['value'] ?? '0';
        }
        $rows[] = $item;
    }

    return $rows;
}

function ga_total(array $report, string $metric): float
{
    $headers = array_column($report['metricHeaders'] ?? [], 'name');
    $index = array_search($metric, $headers, true);
    if ($index === false) {
        return 0;
    }
    return (float) ($report['totals'][0]['metricValues'][$index]['value'] ?? 0);
}

function ga_exact_filter(string $field, string $value): array
{
    return [
        'filter' => [
            'fieldName' => $field,
            'stringFilter' => ['matchType' => 'EXACT', 'value' => $value],
        ],
    ];
}

function ga_begins_filter(string $field, string $value): array
{
    return [
        'filter' => [
            'fieldName' => $field,
            'stringFilter' => ['matchType' => 'BEGINS_WITH', 'value' => $value],
        ],
    ];
}

function ga_and_filter(array ...$filters): array
{
    return ['andGroup' => ['expressions' => $filters]];
}
