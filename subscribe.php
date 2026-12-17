<?php
declare(strict_types=1);

require_once __DIR__ . '/core/helpers.php';

define('MAILING_SUBSCRIBERS_FILE', __DIR__ . '/config/mailing-subscribers.json');
define('MAILING_PENDING_FILE', __DIR__ . '/config/mailing-pending.json');
define('MAILING_SUPPRESSED_FILE', __DIR__ . '/config/mailing-suppressed.json');
define('MAILING_TOKENS_FILE', __DIR__ . '/config/mailing-tokens.json');
define('MAILING_RATE_LIMIT_FILE', __DIR__ . '/config/mailing-rate-limit.json');
define('MAILING_RATE_LIMIT_WINDOW', 900);
define('MAILING_RATE_LIMIT_MAX_ATTEMPTS', 5);
define('MAILING_RATE_LIMIT_GLOBAL_MAX_ATTEMPTS', 30);
define('MAILING_RATE_LIMIT_DOMAIN_WINDOW', 3600);
define('MAILING_RATE_LIMIT_DOMAIN_MAX_ATTEMPTS', 8);
define('MAILING_RATE_LIMIT_EMAIL_WINDOW', 86400);
define('MAILING_RATE_LIMIT_EMAIL_MAX_ATTEMPTS', 2);
define('MAILING_RATE_LIMIT_NET_WINDOW', 86400);
define('MAILING_RATE_LIMIT_NET_MAX_ATTEMPTS', 4);       // altas al día desde una misma red (/24 en IPv4, /48 en IPv6)
define('MAILING_RATE_LIMIT_DAILY_WINDOW', 86400);
define('MAILING_RATE_LIMIT_DAILY_MAX_ATTEMPTS', 40);    // altas al día en todo el sitio
define('MAILING_PENDING_RESEND_WINDOW', 86400);

function subscription_normalize_email(string $email): string {
    return strtolower(trim($email));
}

function subscription_available_prefs(array $config): array {
    $mailing = $config['mailing'] ?? [];
    $autoPodcast = $mailing['auto_podcast'] ?? null;
    if ($autoPodcast === null && !array_key_exists('auto_podcast', $mailing)) {
        $autoPodcast = 'on';
    }
    return [
        'posts' => ($mailing['auto_posts'] ?? 'off') === 'on',
        'itineraries' => ($mailing['auto_itineraries'] ?? 'off') === 'on',
        'podcast' => $autoPodcast === 'on',
        'newsletter' => ($mailing['auto_newsletter'] ?? 'off') === 'on',
    ];
}

function subscription_default_prefs(array $available): array {
    $hasAny = false;
    $prefs = [
        'posts' => false,
        'itineraries' => false,
        'podcast' => false,
        'newsletter' => false,
    ];
    foreach ($prefs as $key => $value) {
        if (!empty($available[$key])) {
            $prefs[$key] = true;
            $hasAny = true;
        }
    }
    if (!$hasAny) {
        return [
            'posts' => true,
            'itineraries' => true,
            'podcast' => true,
            'newsletter' => true,
        ];
    }
    return $prefs;
}

function subscription_load_subscribers(): array {
    if (!is_file(MAILING_SUBSCRIBERS_FILE)) {
        return [];
    }
    $raw = file_get_contents(MAILING_SUBSCRIBERS_FILE);
    if ($raw === false || $raw === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function subscription_save_subscribers(array $list): void {
    $dir = dirname(MAILING_SUBSCRIBERS_FILE);
    nammu_ensure_directory($dir);
    $payload = json_encode(array_values($list), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if ($payload === false) {
        throw new RuntimeException('No se pudo preparar la lista de suscriptores.');
    }
    nammu_atomic_write_file(MAILING_SUBSCRIBERS_FILE, $payload);
    nammu_apply_shared_permissions(MAILING_SUBSCRIBERS_FILE, 0664, $dir);
}

function subscription_load_tokens(): array {
    if (!is_file(MAILING_TOKENS_FILE)) {
        return [];
    }
    $raw = file_get_contents(MAILING_TOKENS_FILE);
    if ($raw === false || $raw === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function subscription_save_tokens(array $tokens): void {
    $dir = dirname(MAILING_TOKENS_FILE);
    nammu_ensure_directory($dir);
    $payload = json_encode($tokens, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if ($payload === false) {
        throw new RuntimeException('No se pudo guardar tokens de mailing.');
    }
    nammu_atomic_write_file(MAILING_TOKENS_FILE, $payload);
    nammu_apply_shared_permissions(MAILING_TOKENS_FILE, 0660, $dir);
}

function subscription_load_pending(): array {
    if (!is_file(MAILING_PENDING_FILE)) {
        return [];
    }
    $raw = file_get_contents(MAILING_PENDING_FILE);
    if ($raw === false || $raw === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function subscription_load_suppressed_map(): array {
    if (!is_file(MAILING_SUPPRESSED_FILE)) {
        return [];
    }
    $raw = file_get_contents(MAILING_SUPPRESSED_FILE);
    if ($raw === false || $raw === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return [];
    }
    $map = [];
    foreach ($decoded as $entry) {
        if (!is_array($entry)) {
            continue;
        }
        $email = subscription_normalize_email((string) ($entry['email'] ?? ''));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $map[$email] = true;
        }
    }
    return $map;
}

function subscription_email_domain_looks_deliverable(string $email): bool {
    $email = subscription_normalize_email($email);
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $domain = strtolower(trim((string) substr(strrchr($email, '@') ?: '', 1)));
    if ($domain === '') {
        return false;
    }
    if (!function_exists('checkdnsrr')) {
        return true;
    }
    return checkdnsrr($domain, 'MX') || checkdnsrr($domain, 'A') || checkdnsrr($domain, 'AAAA');
}

function subscription_client_ip(): string {
    $forwarded = trim((string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
    if ($forwarded !== '') {
        foreach (array_map('trim', explode(',', $forwarded)) as $part) {
            if ($part !== '') {
                return substr($part, 0, 64);
            }
        }
    }
    $remote = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    return $remote !== '' ? substr($remote, 0, 64) : 'unknown';
}

/** Red de la que viene la petición: los ataques de altas falsas rotan direcciones dentro de un mismo rango. */
function subscription_client_network(string $ip): string {
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        return implode('.', array_slice(explode('.', $ip), 0, 3)) . '.0/24';
    }
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
        $packed = @inet_pton($ip);
        return $packed !== false ? bin2hex(substr($packed, 0, 6)) . '::/48' : '';
    }
    return '';
}

function subscription_email_domain(string $email): string {
    $email = subscription_normalize_email($email);
    $parts = explode('@', $email);
    if (count($parts) !== 2) {
        return '';
    }
    return strtolower(trim((string) $parts[1]));
}

function subscription_load_rate_limit_state(): array {
    if (!is_file(MAILING_RATE_LIMIT_FILE)) {
        return [];
    }
    $raw = file_get_contents(MAILING_RATE_LIMIT_FILE);
    if ($raw === false || $raw === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function subscription_save_rate_limit_state(array $state): void {
    $dir = dirname(MAILING_RATE_LIMIT_FILE);
    nammu_ensure_directory($dir);
    $payload = json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if ($payload === false) {
        return;
    }
    nammu_atomic_write_file(MAILING_RATE_LIMIT_FILE, $payload);
    nammu_apply_shared_permissions(MAILING_RATE_LIMIT_FILE, 0664, $dir);
}

function subscription_rate_limit_register(array &$state, string $key, int $now, int $window, int $max): bool {
    if ($key === '') {
        return false;
    }
    $existing = $state[$key] ?? [];
    if (!is_array($existing)) {
        $existing = [];
    }
    $windowStart = $now - $window;
    $filtered = array_values(array_filter($existing, static function ($timestamp) use ($windowStart) {
        return is_int($timestamp) && $timestamp >= $windowStart;
    }));
    $filtered[] = $now;
    $state[$key] = $filtered;
    return count($filtered) > $max;
}

function subscription_rate_limited(string $email = ''): bool {
    $ip = subscription_client_ip();
    $email = subscription_normalize_email($email);
    $domain = subscription_email_domain($email);
    $now = time();
    $state = subscription_load_rate_limit_state();
    $cleaned = [];
    foreach ($state as $key => $timestamps) {
        if (!is_array($timestamps)) {
            continue;
        }
        $filtered = array_values(array_filter($timestamps, static function ($timestamp) use ($now) {
            return is_int($timestamp) && $timestamp >= ($now - MAILING_RATE_LIMIT_EMAIL_WINDOW);
        }));
        if (!empty($filtered)) {
            $cleaned[(string) $key] = $filtered;
        }
    }
    $limited = false;
    $limited = subscription_rate_limit_register($cleaned, 'global', $now, MAILING_RATE_LIMIT_WINDOW, MAILING_RATE_LIMIT_GLOBAL_MAX_ATTEMPTS) || $limited;
    $limited = subscription_rate_limit_register($cleaned, 'ip:' . $ip, $now, MAILING_RATE_LIMIT_WINDOW, MAILING_RATE_LIMIT_MAX_ATTEMPTS) || $limited;
    $limited = subscription_rate_limit_register($cleaned, 'daily', $now, MAILING_RATE_LIMIT_DAILY_WINDOW, MAILING_RATE_LIMIT_DAILY_MAX_ATTEMPTS) || $limited;
    $network = subscription_client_network($ip);
    if ($network !== '') {
        $limited = subscription_rate_limit_register($cleaned, 'net:' . $network, $now, MAILING_RATE_LIMIT_NET_WINDOW, MAILING_RATE_LIMIT_NET_MAX_ATTEMPTS) || $limited;
    }
    if ($domain !== '') {
        $limited = subscription_rate_limit_register($cleaned, 'domain:' . $domain, $now, MAILING_RATE_LIMIT_DOMAIN_WINDOW, MAILING_RATE_LIMIT_DOMAIN_MAX_ATTEMPTS) || $limited;
    }
    if ($email !== '') {
        $limited = subscription_rate_limit_register($cleaned, 'email:' . $email, $now, MAILING_RATE_LIMIT_EMAIL_WINDOW, MAILING_RATE_LIMIT_EMAIL_MAX_ATTEMPTS) || $limited;
    }
    subscription_save_rate_limit_state($cleaned);
    return $limited;
}

function subscription_save_pending(array $pending): void {
    $dir = dirname(MAILING_PENDING_FILE);
    nammu_ensure_directory($dir);
    $payload = json_encode(array_values($pending), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if ($payload === false) {
        throw new RuntimeException('No se pudo preparar la lista de pendientes.');
    }
    nammu_atomic_write_file(MAILING_PENDING_FILE, $payload);
    nammu_apply_shared_permissions(MAILING_PENDING_FILE, 0664, $dir);
}

function subscription_has_recent_pending(array $pending, string $email, int $window = MAILING_PENDING_RESEND_WINDOW): bool {
    $email = subscription_normalize_email($email);
    if ($email === '') {
        return false;
    }
    $minCreatedAt = time() - $window;
    foreach ($pending as $entry) {
        if (!is_array($entry)) {
            continue;
        }
        if (subscription_normalize_email((string) ($entry['email'] ?? '')) !== $email) {
            continue;
        }
        $createdAt = (int) ($entry['created_at'] ?? 0);
        if ($createdAt >= $minCreatedAt) {
            return true;
        }
    }
    return false;
}

function subscription_base_url(): string {
    $fromHelpers = nammu_base_url();
    if ($fromHelpers !== '') {
        return $fromHelpers;
    }
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return $scheme . '://' . $host;
}

function subscription_google_refresh_access_token(string $clientId, string $clientSecret, string $refreshToken): array {
    $postData = http_build_query([
        'client_id' => $clientId,
        'client_secret' => $clientSecret,
        'refresh_token' => $refreshToken,
        'grant_type' => 'refresh_token',
    ]);
    $opts = [
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content' => $postData,
            'timeout' => 12,
            'ignore_errors' => true,
        ],
    ];
    $raw = @file_get_contents('https://oauth2.googleapis.com/token', false, stream_context_create($opts));
    $decoded = json_decode($raw, true);
    if (!is_array($decoded) || isset($decoded['error'])) {
        throw new RuntimeException('No se pudo refrescar el token de Gmail');
    }
    if (isset($decoded['expires_in'])) {
        $decoded['expires_at'] = time() + (int) $decoded['expires_in'];
    }
    return $decoded;
}

function subscription_gmail_send(string $fromEmail, string $fromName, string $to, string $subject, string $body, string $accessToken): bool {
    $boundary = '=_NammuConf_' . bin2hex(random_bytes(6));
    $encodedName = function_exists('mb_encode_mimeheader')
        ? mb_encode_mimeheader($fromName, 'UTF-8', 'Q', "\r\n")
        : '=?UTF-8?B?' . base64_encode($fromName) . '?=';
    $fromHeader = $encodedName . ' <' . $fromEmail . '>';
    $headers = [
        'From: ' . $fromHeader,
        'To: ' . $to,
        'Subject: ' . (function_exists('mb_encode_mimeheader') ? mb_encode_mimeheader($subject, 'UTF-8', 'Q', "\r\n") : '=?UTF-8?B?' . base64_encode($subject) . '?='),
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
    ];
    $messageParts = [
        '--' . $boundary,
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: 7bit',
        '',
        $body,
        '--' . $boundary . '--',
    ];
    $raw = implode("\r\n", array_merge($headers, [''], $messageParts));
    $payload = json_encode(['raw' => rtrim(strtr(base64_encode($raw), '+/', '-_'), '=')]);
    if ($payload === false) {
        return false;
    }
    $opts = [
        'http' => [
            'method' => 'POST',
            'header' => "Authorization: Bearer {$accessToken}\r\nContent-Type: application/json\r\n",
            'content' => $payload,
            'timeout' => 12,
            'ignore_errors' => true,
        ],
    ];
    $resp = @file_get_contents('https://gmail.googleapis.com/gmail/v1/users/me/messages/send', false, stream_context_create($opts));
    if ($resp === false) {
        return false;
    }
    $decoded = json_decode($resp, true);
    return is_array($decoded) && isset($decoded['id']);
}

function subscription_send_confirmation(string $email, string $token, string $siteTitle): void {
    $base = subscription_base_url();
    $link = rtrim($base, '/') . '/subscribe_confirm.php?email=' . urlencode($email) . '&token=' . urlencode($token);
    $siteLabel = $siteTitle !== '' ? $siteTitle : 'tu sitio';
    $subject = 'Confirma tu suscripción a ' . $siteLabel;
    $bodyLines = [
        "Hola,",
        "",
        "Confirma tu suscripción a {$siteLabel} haciendo clic en el enlace:",
        $link,
        "",
        "Si no solicitaste esta suscripción, ignora este mensaje.",
    ];
    $body = implode("\n", $bodyLines);

    // Intenta Gmail si está configurado
    $config = nammu_load_config();
    $mailing = $config['mailing'] ?? [];
    $clientId = $mailing['client_id'] ?? '';
    $clientSecret = $mailing['client_secret'] ?? '';
    $fromEmail = $mailing['gmail_address'] ?? '';
    $tokens = subscription_load_tokens();
    $refresh = $tokens['refresh_token'] ?? '';

    $sent = false;
    if ($clientId !== '' && $clientSecret !== '' && $fromEmail !== '' && $refresh !== '') {
        try {
            $refreshed = subscription_google_refresh_access_token($clientId, $clientSecret, $refresh);
            $accessToken = $refreshed['access_token'] ?? '';
            if ($accessToken !== '') {
                $fromName = $config['site_author'] ?? ($config['site_name'] ?? 'Nammu');
                $sent = subscription_gmail_send($fromEmail, $fromName, $email, $subject, $body, $accessToken);
                $tokens['access_token'] = $accessToken;
                if (isset($refreshed['expires_at'])) {
                    $tokens['expires_at'] = $refreshed['expires_at'];
                }
                subscription_save_tokens($tokens);
            }
        } catch (Throwable $e) {
            $sent = false;
        }
    }

    if ($sent) {
        return;
    }

    // Fallback a mail()
    $headers = [];
    $fromName = $siteTitle !== '' ? $siteTitle : 'Nammu';
    $encodedName = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
    $headers[] = 'From: ' . $encodedName . ' <no-reply@' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '>';
    $headers[] = 'Content-Type: text/plain; charset=UTF-8';
    @mail($email, $subject, $body, implode("\r\n", $headers));
}

function subscription_redirect(string $to, array $params = []): void {
    $separator = str_contains($to, '?') ? '&' : '?';
    if (!empty($params)) {
        $to .= $separator . http_build_query($params);
    }
    header('Location: ' . $to);
    exit;
}

$referer = $_SERVER['HTTP_REFERER'] ?? '/';
$postedBack = $_POST['back'] ?? '';
$backRaw = $postedBack !== '' ? $postedBack : $referer;
$back = filter_var($backRaw, FILTER_VALIDATE_URL) ? $backRaw : '/';
// Evita redirecciones externas
$currentHost = $_SERVER['HTTP_HOST'] ?? '';
$parsedBack = parse_url($back);
if (!empty($parsedBack['host']) && $currentHost !== '' && $parsedBack['host'] !== $currentHost) {
    $back = '/';
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    subscription_redirect($back, ['sub_error' => 1]);
}

$honeypot = trim((string) ($_POST['website'] ?? ''));
if ($honeypot !== '') {
    $successBase = subscription_base_url();
    $successPath = rtrim((string) parse_url($successBase, PHP_URL_PATH), '/');
    if ($successPath === '') {
        $successPath = '';
    }
    $successUrl = $successPath . '/avisos';
    subscription_redirect($successUrl, ['sub_sent' => 1]);
}

$formIssuedAt = (int) ($_POST['subscription_issued_at'] ?? 0);
$formToken = trim((string) ($_POST['subscription_token'] ?? ''));
if (!function_exists('nammu_public_subscription_form_is_valid') || !nammu_public_subscription_form_is_valid($formToken, $formIssuedAt, 'subscribe')) {
    $successBase = subscription_base_url();
    $successPath = rtrim((string) parse_url($successBase, PHP_URL_PATH), '/');
    if ($successPath === '') {
        $successPath = '';
    }
    $successUrl = $successPath . '/avisos';
    subscription_redirect($successUrl, ['sub_sent' => 1]);
}

$email = subscription_normalize_email($_POST['subscriber_email'] ?? '');
if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    subscription_redirect($back, ['sub_error' => 1]);
}

if (subscription_rate_limited($email)) {
    $successBase = subscription_base_url();
    $successPath = rtrim((string) parse_url($successBase, PHP_URL_PATH), '/');
    if ($successPath === '') {
        $successPath = '';
    }
    $successUrl = $successPath . '/avisos';
    subscription_redirect($successUrl, ['sub_sent' => 1]);
}

$suppressed = subscription_load_suppressed_map();
if (isset($suppressed[$email]) || !subscription_email_domain_looks_deliverable($email)) {
    $successBase = subscription_base_url();
    $successPath = rtrim((string) parse_url($successBase, PHP_URL_PATH), '/');
    if ($successPath === '') {
        $successPath = '';
    }
    $successUrl = $successPath . '/avisos';
    subscription_redirect($successUrl, ['sub_sent' => 1]);
}

$pending = subscription_load_pending();
$pending = array_values(array_filter($pending, static function ($item) {
    if (!is_array($item)) {
        return false;
    }
    $createdAt = (int) ($item['created_at'] ?? 0);
    return $createdAt >= (time() - (30 * 86400));
}));
if (subscription_has_recent_pending($pending, $email)) {
    $successBase = subscription_base_url();
    $successPath = rtrim((string) parse_url($successBase, PHP_URL_PATH), '/');
    if ($successPath === '') {
        $successPath = '';
    }
    $successUrl = $successPath . '/avisos';
    subscription_redirect($successUrl, ['sub_sent' => 1]);
}
$token = bin2hex(random_bytes(16));
$configData = nammu_load_config();
$availablePrefs = subscription_available_prefs($configData);
$prefsDefault = subscription_default_prefs($availablePrefs);
$forceAll = ($_POST['force_all'] ?? '') === '1';
if ($forceAll) {
    $prefsDefault = [
        'posts' => true,
        'itineraries' => true,
        'podcast' => true,
        'newsletter' => true,
    ];
}
$siteTitle = isset($configData['site_name']) && is_string($configData['site_name']) ? trim($configData['site_name']) : '';
$pendingEntry = [
    'email' => $email,
    'token' => $token,
    'created_at' => time(),
    'prefs' => $prefsDefault,
];
$pending = array_values(array_filter($pending, static function ($item) use ($email) {
    return !is_array($item) || ($item['email'] ?? '') !== $email;
}));
$pending[] = $pendingEntry;
try {
    subscription_save_pending($pending);
    subscription_send_confirmation($email, $token, $siteTitle);
} catch (Throwable $e) {
    subscription_redirect($back, ['sub_error' => 1]);
}

$successBase = subscription_base_url();
$successPath = rtrim((string) parse_url($successBase, PHP_URL_PATH), '/');
if ($successPath === '') {
    $successPath = '';
}
$successUrl = $successPath . '/avisos';
subscription_redirect($successUrl, ['sub_sent' => 1]);
