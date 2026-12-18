<?php
/**
 * ZapRadar — cidade aproximada do visitante pelo IP (para ser usada como
 * fallback local caso os provedores externos do navegador falhem).
 *
 * Uso: geo.php
 * Resposta: {"ok":true,"city":"São Paulo","region":"SP","country":"BR","lat":-23.5,"lng":-46.6}
 */
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Access-Control-Allow-Origin: *');

function respond(array $data): void
{
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function client_ip(): string
{
    foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR'] as $key) {
        if (!empty($_SERVER[$key])) {
            $ip = trim(explode(',', (string) $_SERVER[$key])[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }
    }
    return '';
}

function http_json(string $url): ?array
{
    $ctx = stream_context_create([
        'http' => [
            'method' => 'GET',
            'header' => "User-Agent: Mozilla/5.0\r\nAccept: application/json\r\n",
            'timeout' => 5,
            'ignore_errors' => true,
        ],
        'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
    ]);
    $body = @file_get_contents($url, false, $ctx);
    if (!is_string($body) || $body === '') {
        return null;
    }
    $data = json_decode($body, true);
    return is_array($data) ? $data : null;
}

$ip = client_ip();
$isPublic = $ip !== '' && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);

if (!$isPublic) {
    respond(['ok' => false, 'city' => '']);
}

// 1) ipwho.is
$data = http_json('https://ipwho.is/' . rawurlencode($ip));
if (is_array($data) && !empty($data['success']) && !empty($data['city'])) {
    respond([
        'ok' => true,
        'city' => $data['city'],
        'region' => $data['region'] ?? '',
        'country' => $data['country_code'] ?? '',
        'lat' => $data['latitude'] ?? null,
        'lng' => $data['longitude'] ?? null,
    ]);
}

// 2) ipapi.co
$data = http_json('https://ipapi.co/' . rawurlencode($ip) . '/json/');
if (is_array($data) && empty($data['error']) && !empty($data['city'])) {
    respond([
        'ok' => true,
        'city' => $data['city'],
        'region' => $data['region'] ?? '',
        'country' => $data['country_code'] ?? '',
        'lat' => $data['latitude'] ?? null,
        'lng' => $data['longitude'] ?? null,
    ]);
}

respond(['ok' => false, 'city' => '']);
