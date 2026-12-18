<?php
/**
 * ZapRadar — foto de perfil pública do WhatsApp.
 *
 * Uso: profile-picture.php?phone=5511987654321   (api-wa-pic.php é um alias)
 * Resposta: {"success":true,"phone":"5511987654321","photo":"https://...","urlImage":"https://..."}
 *
 * Fontes (em ordem):
 *   1) WPP_PROVIDER_URL (opcional) — seu próprio provedor/API de perfil do WhatsApp.
 *      O texto {phone} é substituído pelo número em E.164 sem "+".
 *   2) whatsapp-dp-api.vercel.app/api/dp?phone=... — API pública de fotos de perfil.
 *   3) whatsapp.com/pn?phone=... — página pública de contato do WhatsApp.
 */
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Access-Control-Allow-Origin: *');

function respond(array $data, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Normaliza para E.164 sem "+", priorizando o DDI 55 (Brasil).
 * Aceita: 5511987654321, 11987654321, +55 (11) 98765-4321.
 */
function normalize_phone(string $raw): string
{
    $digits = preg_replace('/\D+/', '', $raw) ?? '';
    if ($digits === '') {
        return '';
    }

    // Número local brasileiro (10 a 11 dígitos): adiciona o DDI 55.
    if (strlen($digits) >= 10 && strlen($digits) <= 11) {
        $digits = '55' . $digits;
    }

    // Número com DDI +55 sem o 9º dígito (formato antigo).
    if (strlen($digits) === 12 && str_starts_with($digits, '55')) {
        $digits = substr($digits, 0, 4) . '9' . substr($digits, 4);
    }

    return substr($digits, 0, 15);
}

/**
 * @return array{ok:bool,body:string,status:int,content_type:string}
 */
function http_get(string $url, array $extraHeaders = []): array
{
    $headers = array_merge([
        'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36',
        'Accept: text/html,application/xhtml+xml,application/json;q=0.9,*/*;q=0.8',
        'Accept-Language: pt-BR,pt;q=0.9,en;q=0.8',
    ], $extraHeaders);

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_ENCODING => '',
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $contentType = (string) (curl_getinfo($ch, CURLINFO_CONTENT_TYPE) ?: '');
        curl_close($ch);

        return [
            'ok' => $body !== false && $status >= 200 && $status < 300,
            'body' => is_string($body) ? $body : '',
            'status' => $status,
            'content_type' => $contentType,
        ];
    }

    $ctx = stream_context_create([
        'http' => [
            'method' => 'GET',
            'header' => implode("\r\n", $headers) . "\r\n",
            'timeout' => 10,
            'ignore_errors' => true,
        ],
    ]);
    $body = @file_get_contents($url, false, $ctx);
    $status = 0;
    if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
        $status = (int) $m[1];
    }

    return [
        'ok' => $body !== false && $status >= 200 && $status < 300,
        'body' => is_string($body) ? $body : '',
        'status' => $status,
        'content_type' => '',
    ];
}

function is_whatsapp_photo_url(string $url): bool
{
    $u = strtolower($url);
    if (!str_starts_with($u, 'https://')) {
        return false;
    }
    return str_contains($u, 'pps.whatsapp.net')
        || str_contains($u, 'mmg.whatsapp.net')
        || preg_match('/\.(jpe?g|png|webp)(\?|$)/', $u) === 1;
}

/**
 * 1) Provedor opcional (WPP_PROVIDER_URL). Resposta JSON esperada com
 *    uma das chaves: photo, urlImage, image, url, profilePic.
 */
function lookup_via_provider(string $phone): ?string
{
    $template = getenv('WPP_PROVIDER_URL') ?: '';
    if ($template === '') {
        return null;
    }

    $url = str_replace('{phone}', rawurlencode($phone), $template);
    $res = http_get($url, ['Accept: application/json']);
    if (!$res['ok'] || $res['body'] === '') {
        return null;
    }

    $data = json_decode($res['body'], true);
    if (!is_array($data)) {
        return null;
    }

    $keys = ['photo', 'urlImage', 'image', 'url', 'profilePic', 'profile_picture'];
    foreach ($keys as $key) {
        if (!empty($data[$key]) && is_string($data[$key])) {
            return $data[$key];
        }
    }
    if (!empty($data['data']) && is_array($data['data'])) {
        foreach ($keys as $key) {
            if (!empty($data['data'][$key]) && is_string($data['data'][$key])) {
                return $data['data'][$key];
            }
        }
    }

    return null;
}

/**
 * 2) Página pública de contato do WhatsApp.
 */
function lookup_via_whatsapp_page(string $phone): ?string
{
    $res = http_get('https://www.whatsapp.com/pn?phone=' . rawurlencode('+' . $phone));
    if (!$res['ok'] || $res['body'] === '') {
        return null;
    }

    $body = $res['body'];

    // og:image pode vir invertido (content antes de property).
    if (preg_match('/<meta[^>]+property=["\']og:image["\'][^>]+content=["\']([^"\']+)["\']/i', $body, $m)
        || preg_match('/<meta[^>]+content=["\']([^"\']+)["\'][^>]+property=["\']og:image["\']/i', $body, $m)) {
        $candidate = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5);
        if (is_whatsapp_photo_url($candidate)) {
            return $candidate;
        }
    }

    if (preg_match('/https:\/\/pps\.whatsapp\.net\/[^\s"\'<>\\\\]+/', $body, $m)) {
        return html_entity_decode($m[0], ENT_QUOTES | ENT_HTML5);
    }

    return null;
}

$rawPhone = (string) ($_GET['phone'] ?? $_GET['number'] ?? '');
$phone = normalize_phone($rawPhone);

if ($phone === '' || strlen($phone) < 12) {
    respond(['success' => false, 'photo' => '', 'urlImage' => '', 'error' => 'Número inválido. Informe com o DDI (ex.: 5511987654321).'], 400);
}

function lookup_via_dp_api(string $phone): ?string
{
    $res = http_get('https://whatsapp-dp-api.vercel.app/api/dp?phone=' . rawurlencode($phone), ['Accept: application/json']);
    if (!$res['ok'] || $res['body'] === '') {
        return null;
    }

    $data = json_decode($res['body'], true);
    if (!is_array($data)) {
        return null;
    }

    if (!empty($data['dp_url']) && is_string($data['dp_url'])) {
        return $data['dp_url'];
    }
    if (!empty($data['status']) && $data['status'] === 'success') {
        return 'https://whatsapp-dp-api.vercel.app/?view=' . rawurlencode($phone);
    }

    return null;
}

$photo = lookup_via_provider($phone);
if ($photo === null) {
    $photo = lookup_via_dp_api($phone);
}
if ($photo === null) {
    $photo = lookup_via_whatsapp_page($phone);
}

if ($photo === null) {
    respond(['success' => false, 'phone' => $phone, 'photo' => '', 'urlImage' => '', 'error' => 'Foto de perfil não disponível para este número.'], 404);
}

respond([
    'success' => true,
    'phone' => $phone,
    'photo' => $photo,
    'urlImage' => $photo,
]);
