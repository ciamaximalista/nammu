<?php

declare(strict_types=1);

use Nammu\Core\Post;

function nammu_ensure_directory(string $directory, int $permissions = 02775): bool
{
    $directory = rtrim($directory, '/');
    if ($directory === '') {
        return false;
    }
    $permissions |= 02000;
    $fallbackPermissions = $permissions & ~02000;

    clearstatcache(true, $directory);
    if (is_dir($directory)) {
        @chmod($directory, $permissions);
        return true;
    }

    if (
        @mkdir($directory, $permissions, true)
        || @mkdir($directory, $fallbackPermissions, true)
        || is_dir($directory)
    ) {
        @chmod($directory, $permissions);
        return true;
    }

    return false;
}

function nammu_apply_shared_permissions(string $path, int $permissions = 0664, ?string $referenceDirectory = null): void
{
    $referenceDirectory = $referenceDirectory !== null && $referenceDirectory !== ''
        ? $referenceDirectory
        : dirname($path);
    clearstatcache(true, $referenceDirectory);
    $group = @filegroup($referenceDirectory);
    if (is_int($group)) {
        @chgrp($path, $group);
    }
    @chmod($path, $permissions);
}

function nammu_default_backup_dir(?string $root = null): string
{
    $root = $root !== null && trim($root) !== '' ? rtrim(trim($root), '/') : dirname(__DIR__);
    return $root . '/backups';
}

function nammu_normalize_backup_dir(string $path, ?string $root = null): string
{
    $path = trim(str_replace("\0", '', $path));
    $root = $root !== null && trim($root) !== '' ? rtrim(trim($root), '/') : dirname(__DIR__);
    if ($path === '') {
        return nammu_default_backup_dir($root);
    }
    if ($path[0] !== '/') {
        $path = $root . '/' . $path;
    }
    return rtrim((string) preg_replace('#/+#', '/', $path), '/');
}

function nammu_backup_dir(array $config = [], ?string $root = null): string
{
    $root = $root !== null && trim($root) !== '' ? rtrim(trim($root), '/') : dirname(__DIR__);
    $settings = is_array($config['backups'] ?? null) ? $config['backups'] : [];
    $path = trim((string) ($settings['directory'] ?? ''));
    $directory = nammu_normalize_backup_dir($path, $root);
    if ($path === '' || $directory === nammu_default_backup_dir($root)) {
        return $directory;
    }
    $siteDirectory = trim(basename($root));
    if ($siteDirectory === '' || basename($directory) === $siteDirectory) {
        return $directory;
    }
    return $directory . '/' . $siteDirectory;
}

/**
 * Nammu ya no escribe cookies a los visitantes. Esta función sólo se conserva para caducar las que quedaron en
 * navegadores antiguos (nammu_expire_legacy_cookies) y para la sesión de administración.
 */
function nammu_set_cookie(string $name, string $value, int $expires, bool $httpOnly = true, string $sameSite = 'Lax'): void
{
    $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    if (PHP_VERSION_ID >= 70300) {
        setcookie($name, $value, [
            'expires' => $expires,
            'path' => '/',
            'secure' => $secure,
            'httponly' => $httpOnly,
            'samesite' => $sameSite,
        ]);
        return;
    }
    setcookie($name, $value, $expires, '/', '', $secure, $httpOnly);
}

function nammu_base_url(): string
{
    $explicit = getenv('NAMMU_BASE_URL');
    if ($explicit !== false && $explicit !== '') {
        return rtrim($explicit, '/');
    }

    $host = $_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '';
    $host = trim($host);
    if ($host === '') {
        return '';
    }

    $scheme = 'http';
    if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
        $forwarded = explode(',', (string) $_SERVER['HTTP_X_FORWARDED_PROTO']);
        $schemeCandidate = strtolower(trim($forwarded[0]));
        if (in_array($schemeCandidate, ['http', 'https'], true)) {
            $scheme = $schemeCandidate;
        }
    } elseif (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        $scheme = 'https';
    } elseif (!empty($_SERVER['REQUEST_SCHEME'])) {
        $schemeCandidate = strtolower((string) $_SERVER['REQUEST_SCHEME']);
        if (in_array($schemeCandidate, ['http', 'https'], true)) {
            $scheme = $schemeCandidate;
        }
    }

    $scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
    $dir = str_replace('\\', '/', dirname($scriptName !== '' ? $scriptName : '/'));
    if ($dir === '/' || $dir === '.') {
        $dir = '';
    } else {
        $dir = rtrim($dir, '/');
    }

    $portSuffix = '';
    if (isset($_SERVER['SERVER_PORT']) && !str_contains($host, ':')) {
        $port = (int) $_SERVER['SERVER_PORT'];
        if (($scheme === 'http' && $port !== 80) || ($scheme === 'https' && $port !== 443)) {
            $portSuffix = ':' . $port;
        }
    }

    return rtrim($scheme . '://' . $host . $portSuffix . $dir, '/');
}

function nammu_multi_instance_settings(array $config): array
{
    $settings = is_array($config['multi_instance'] ?? null) ? $config['multi_instance'] : [];
    $normalized = [
        'enabled' => (($settings['enabled'] ?? 'off') === 'on') ? 'on' : 'off',
        'cluster' => trim((string) ($settings['cluster'] ?? '')),
        'shared_cache_dir' => trim((string) ($settings['shared_cache_dir'] ?? '')),
        'shared_queue_dir' => trim((string) ($settings['shared_queue_dir'] ?? '')),
        'instances_root_dir' => trim((string) ($settings['instances_root_dir'] ?? '')),
        'scheduler_mode' => trim((string) ($settings['scheduler_mode'] ?? 'standalone')),
    ];
    if (!in_array($normalized['scheduler_mode'], ['standalone', 'central'], true)) {
        $normalized['scheduler_mode'] = 'standalone';
    }
    return $normalized;
}

function nammu_multi_instance_shared_queue_dir(array $config): string
{
    $settings = nammu_multi_instance_settings($config);
    if (($settings['enabled'] ?? 'off') !== 'on') {
        return '';
    }
    $path = trim((string) ($settings['shared_queue_dir'] ?? ''));
    if ($path === '') {
        return '';
    }
    return rtrim($path, '/');
}

function nammu_multi_instance_local_host(array $config): string
{
    $baseUrl = trim((string) ($config['site_url'] ?? ''));
    if ($baseUrl === '') {
        $baseUrl = nammu_base_url();
    }
    $host = parse_url($baseUrl, PHP_URL_HOST);
    return is_string($host) ? strtolower(trim($host)) : '';
}

function nammu_multi_instance_remote_host_state_file(array $config): string
{
    $queueDir = nammu_multi_instance_shared_queue_dir($config);
    if ($queueDir === '') {
        return '';
    }
    return $queueDir . '/remote-host-state.json';
}

function nammu_multi_instance_remote_host_lock_file(array $config): string
{
    $queueDir = nammu_multi_instance_shared_queue_dir($config);
    if ($queueDir === '') {
        return '';
    }
    return $queueDir . '/remote-host-state.lock';
}

function nammu_multi_instance_remote_host_for_url(string $url, array $config): string
{
    $url = trim($url);
    if ($url === '' || !preg_match('#^https?://#i', $url)) {
        return '';
    }
    $host = parse_url($url, PHP_URL_HOST);
    $host = is_string($host) ? strtolower(trim($host)) : '';
    if ($host === '') {
        return '';
    }
    $localHost = nammu_multi_instance_local_host($config);
    if ($localHost !== '' && $host === $localHost) {
        return '';
    }
    if (nammu_multi_instance_shared_queue_dir($config) === '') {
        return '';
    }
    return $host;
}

function nammu_multi_instance_remote_host_with_lock(array $config, callable $callback)
{
    $lockFile = nammu_multi_instance_remote_host_lock_file($config);
    $stateFile = nammu_multi_instance_remote_host_state_file($config);
    if ($lockFile === '' || $stateFile === '') {
        return null;
    }
    $dir = dirname($stateFile);
    if (!is_dir($dir)) {
        nammu_ensure_directory($dir);
    }
    $handle = @fopen($lockFile, 'c+');
    if (!is_resource($handle)) {
        return null;
    }
    try {
        if (!@flock($handle, LOCK_EX)) {
            return null;
        }
        $raw = @file_get_contents($stateFile);
        $state = json_decode((string) $raw, true);
        if (!is_array($state)) {
            $state = ['hosts' => []];
        }
        $state['hosts'] = is_array($state['hosts'] ?? null) ? $state['hosts'] : [];
        $result = $callback($state);
        $payload = json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (is_string($payload)) {
            nammu_atomic_write_file($stateFile, $payload);
        }
        return $result;
    } finally {
        @flock($handle, LOCK_UN);
        fclose($handle);
    }
}

function nammu_multi_instance_remote_host_before_request(string $url, array $config, int $maxWaitMs = 1200): void
{
    $host = nammu_multi_instance_remote_host_for_url($url, $config);
    if ($host === '') {
        return;
    }
    $sleepMicros = 0;
    nammu_multi_instance_remote_host_with_lock($config, static function (array &$state) use ($host, $maxWaitMs, &$sleepMicros): void {
        $now = microtime(true);
        $hostState = is_array($state['hosts'][$host] ?? null) ? $state['hosts'][$host] : [];
        $nextAllowed = max(
            (float) ($hostState['next_allowed_at'] ?? 0),
            (float) ($hostState['backoff_until'] ?? 0)
        );
        $waitSeconds = max(0.0, $nextAllowed - $now);
        if ($waitSeconds > 0) {
            $sleepMicros = (int) min((float) $maxWaitMs * 1000.0, $waitSeconds * 1000000.0);
            $now += ($sleepMicros / 1000000.0);
        }
        $hostState['next_allowed_at'] = $now + 0.35;
        $hostState['updated_at'] = gmdate(DATE_ATOM);
        $state['hosts'][$host] = $hostState;
    });
    if ($sleepMicros > 0) {
        usleep($sleepMicros);
    }
}

function nammu_multi_instance_remote_host_after_request(string $url, array $config, int $status): void
{
    $host = nammu_multi_instance_remote_host_for_url($url, $config);
    if ($host === '') {
        return;
    }
    nammu_multi_instance_remote_host_with_lock($config, static function (array &$state) use ($host, $status): void {
        $now = microtime(true);
        $hostState = is_array($state['hosts'][$host] ?? null) ? $state['hosts'][$host] : [];
        $failures = (int) ($hostState['failures'] ?? 0);
        $isSuccess = $status >= 200 && $status < 400;
        $isBackoffStatus = ($status === 0 || $status === 429 || $status === 503 || $status === 504 || ($status >= 500 && $status <= 599));
        if ($isSuccess) {
            $hostState['failures'] = 0;
            $hostState['backoff_until'] = 0;
        } elseif ($isBackoffStatus) {
            $failures++;
            $hostState['failures'] = $failures;
            $delay = min(300, (int) pow(2, min($failures, 8)));
            $hostState['backoff_until'] = $now + $delay;
        }
        $hostState['last_status'] = $status;
        $hostState['updated_at'] = gmdate(DATE_ATOM);
        $state['hosts'][$host] = $hostState;
    });
}

function nammu_route_path(): string
{
    $requestUri = $_SERVER['REQUEST_URI'] ?? '/';
    $path = parse_url($requestUri, PHP_URL_PATH) ?? '/';

    $scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
    $baseDir = str_replace('\\', '/', dirname($scriptName));
    $baseDir = $baseDir === '/' ? '' : rtrim($baseDir, '/');

    if ($baseDir !== '' && str_starts_with($path, $baseDir)) {
        $path = substr($path, strlen($baseDir));
        if ($path === false || $path === '') {
            $path = '/';
        }
    }

    return $path === '' ? '/' : $path;
}

/*
 * Estadísticas sin cookies (método Plausible, nativo en Nammu).
 *
 * No se escribe nada en el navegador ni se pide consentimiento. El visitante único del día es un hash de
 * (sal del día + IP + navegador + sitio). La sal se genera cada día y no se conserva, así que el hash no se
 * puede invertir ni enlazar con el de otro día; la IP nunca se guarda. La página vista la envía un JS mínimo
 * (beacon) a /__estadisticas con un descriptor firmado por el servidor, de modo que sólo cuentan navegadores
 * reales y no se pueden inventar páginas. Los bots se registran aparte, en el servidor, por su User-Agent.
 */
function nammu_analytics_salt_file_path(): string
{
    return dirname(__DIR__) . '/config/analytics-salt.json';
}

function nammu_analytics_daily_salt(): string
{
    static $cached = null;
    $today = date('Y-m-d');
    if (is_array($cached) && ($cached['date'] ?? '') === $today && ($cached['salt'] ?? '') !== '') {
        return (string) $cached['salt'];
    }
    $file = nammu_analytics_salt_file_path();
    $stored = is_file($file) ? json_decode((string) @file_get_contents($file), true) : null;
    if (is_array($stored) && ($stored['date'] ?? '') === $today && trim((string) ($stored['salt'] ?? '')) !== '') {
        $cached = ['date' => $today, 'salt' => (string) $stored['salt']];
        return (string) $stored['salt'];
    }
    try {
        $salt = bin2hex(random_bytes(32));
    } catch (Throwable $e) {
        $salt = hash('sha256', uniqid('', true) . mt_rand());
    }
    nammu_ensure_directory(dirname($file));
    $payload = json_encode(['date' => $today, 'salt' => $salt], JSON_UNESCAPED_SLASHES);
    if (is_string($payload)) {
        nammu_atomic_write_file($file, $payload);
        nammu_apply_shared_permissions($file, 0640, dirname($file));
    }
    $cached = ['date' => $today, 'salt' => $salt];
    return $salt;
}

function nammu_visitor_hash(?string $ip = null, ?string $userAgent = null): string
{
    $ip = trim((string) ($ip ?? ($_SERVER['REMOTE_ADDR'] ?? '')));
    $userAgent = trim((string) ($userAgent ?? ($_SERVER['HTTP_USER_AGENT'] ?? '')));
    $host = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? '')));
    return substr(hash('sha256', nammu_analytics_daily_salt() . '|' . $ip . '|' . $userAgent . '|' . $host), 0, 32);
}

function nammu_stats_beacon_path(): string
{
    return '/__estadisticas';
}

/**
 * Descriptor firmado de la página vista que el navegador devuelve en el beacon. Sólo vale el día de su emisión.
 */
function nammu_stats_beacon_descriptor(string $type = '', string $slug = '', string $title = ''): string
{
    $payload = [
        'd' => date('Y-m-d'),
        't' => $type,
        's' => $slug,
        'n' => mb_substr($title, 0, 200, 'UTF-8'),
    ];
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($json)) {
        return '';
    }
    $encoded = nammu_base64url_encode($json);
    return $encoded . '.' . nammu_base64url_encode(hash_hmac('sha256', $encoded, nammu_mailing_secret(), true));
}

function nammu_stats_beacon_descriptor_decode(string $descriptor): ?array
{
    $descriptor = trim($descriptor);
    if ($descriptor === '' || strlen($descriptor) > 4096 || substr_count($descriptor, '.') !== 1) {
        return null;
    }
    [$encoded, $signature] = explode('.', $descriptor, 2);
    $expected = nammu_base64url_encode(hash_hmac('sha256', $encoded, nammu_mailing_secret(), true));
    if ($encoded === '' || !hash_equals($expected, $signature)) {
        return null;
    }
    $payload = json_decode(nammu_base64url_decode($encoded), true);
    if (!is_array($payload) || ($payload['d'] ?? '') !== date('Y-m-d')) {
        return null;
    }
    return [
        'type' => (string) ($payload['t'] ?? ''),
        'slug' => (string) ($payload['s'] ?? ''),
        'title' => (string) ($payload['n'] ?? ''),
    ];
}

function nammu_stats_pending_pageview(): ?array
{
    $pending = $GLOBALS['nammu_pending_pageview'] ?? null;
    return is_array($pending) ? $pending : null;
}

/**
 * Caduca las cookies que Nammu ponía antes (consentimiento, id de visitante, progreso de itinerarios, anuncio
 * cerrado) en los navegadores que todavía las tengan. Se llama al pintar el layout.
 */
function nammu_expire_legacy_cookies(): void
{
    if (headers_sent() || empty($_COOKIE)) {
        return;
    }
    foreach (array_keys($_COOKIE) as $name) {
        $name = (string) $name;
        if (
            $name === 'nammu_stats_consent'
            || $name === 'nammu_stats_uid'
            || $name === 'nammu_stats_referrer'
            || $name === 'nammu_ad_closed'
            || $name === 'nammu_newsletter_access'
            || $name === 'nammu_rejected_origin'
            || str_starts_with($name, 'nammu_itinerary_progress_')
        ) {
            nammu_set_cookie($name, '', time() - 86400);
        }
    }
}

function nammu_analytics_file_path(): string
{
    return dirname(__DIR__) . '/config/analytics.json';
}

function nammu_analytics_last_good_file_path(): string
{
    return dirname(__DIR__) . '/config/analytics.last-good.json';
}

function nammu_default_analytics_payload(): array
{
    return [
        'visitors' => ['daily' => []],
        'content' => ['posts' => [], 'pages' => []],
        'itineraries' => ['items' => []],
        'platform' => ['daily' => []],
        'sources' => ['daily' => []],
        'bots' => ['daily' => []],
        'searches' => ['daily' => []],
        'updated_at' => 0,
    ];
}

function nammu_decode_analytics_payload(string $raw): ?array
{
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return null;
    }
    $decoded['visitors'] = $decoded['visitors'] ?? ['daily' => []];
    $decoded['content'] = $decoded['content'] ?? ['posts' => [], 'pages' => []];
    $decoded['itineraries'] = $decoded['itineraries'] ?? ['items' => []];
    $decoded['platform'] = $decoded['platform'] ?? ['daily' => []];
    $decoded['sources'] = $decoded['sources'] ?? ['daily' => []];
    $decoded['bots'] = $decoded['bots'] ?? ['daily' => []];
    $decoded['searches'] = $decoded['searches'] ?? ['daily' => []];
    $decoded['updated_at'] = (int) ($decoded['updated_at'] ?? 0);
    return $decoded;
}

/**
 * Cabeceras de la última respuesta HTTP obtenida con file_get_contents() y un stream wrapper http(s).
 *
 * PHP 8.4 añadió http_get_last_response_headers() y PHP 8.5 declaró obsoleta la variable local
 * $http_response_header. Para seguir funcionando de 8.0 en adelante, quien llama pasa
 * `$http_response_header ?? null` (la forma `??` no dispara la deprecación) y aquí se prefiere la
 * función nativa cuando existe.
 *
 * @return string[]
 */
function nammu_last_response_headers(?array $fallback = null): array
{
    if (function_exists('http_get_last_response_headers')) {
        $headers = http_get_last_response_headers();
        if (is_array($headers)) {
            return $headers;
        }
    }
    return is_array($fallback) ? $fallback : [];
}

function nammu_atomic_write_file(string $file, string $payload): bool
{
    $dir = dirname($file);
    nammu_ensure_directory($dir);
    try {
        $suffix = bin2hex(random_bytes(4));
    } catch (Throwable $e) {
        $suffix = dechex((int) (microtime(true) * 1000000));
    }
    $tmp = $file . '.tmp-' . getmypid() . '-' . $suffix;
    $ok = @file_put_contents($tmp, $payload, LOCK_EX);
    if ($ok === false) {
        @unlink($tmp);
        return false;
    }
    nammu_apply_shared_permissions($tmp, 0664, $dir);
    if (!@rename($tmp, $file)) {
        @unlink($tmp);
        return false;
    }
    nammu_apply_shared_permissions($file, 0664, $dir);
    return true;
}

/**
 * Cerrojo de escritura de analytics.json. Cada registro hace leer-modificar-guardar sobre un JSON de varios MB;
 * sin cerrojo, dos peticiones a la vez se pisaban y una perdía sus datos. Se toma al cargar "para actualizar"
 * (nammu_load_analytics(true)) y se suelta al guardar o con nammu_analytics_unlock().
 */
function nammu_analytics_lock(): void
{
    if (!empty($GLOBALS['nammu_analytics_lock_handle'])) {
        return;
    }
    $lockFile = nammu_analytics_file_path() . '.lock';
    nammu_ensure_directory(dirname($lockFile));
    $handle = @fopen($lockFile, 'c+');
    if (!is_resource($handle)) {
        return;
    }
    if (!@flock($handle, LOCK_EX)) {
        @fclose($handle);
        return;
    }
    nammu_apply_shared_permissions($lockFile, 0664, dirname($lockFile));
    $GLOBALS['nammu_analytics_lock_handle'] = $handle;
}

function nammu_analytics_unlock(): void
{
    $handle = $GLOBALS['nammu_analytics_lock_handle'] ?? null;
    if (is_resource($handle)) {
        @flock($handle, LOCK_UN);
        @fclose($handle);
    }
    $GLOBALS['nammu_analytics_lock_handle'] = null;
}

function nammu_load_analytics(bool $forUpdate = false): array
{
    if ($forUpdate) {
        nammu_analytics_lock();
    }
    $file = nammu_analytics_file_path();
    $lastGood = nammu_analytics_last_good_file_path();
    if (!is_file($file)) {
        if (is_file($lastGood)) {
            $fallbackRaw = @file_get_contents($lastGood);
            if (is_string($fallbackRaw) && $fallbackRaw !== '') {
                $fallback = nammu_decode_analytics_payload($fallbackRaw);
                if (is_array($fallback)) {
                    error_log('Analytics recovery: analytics.json missing, restoring from analytics.last-good.json');
                    nammu_atomic_write_file($file, $fallbackRaw);
                    return $fallback;
                }
            }
        }
        return nammu_default_analytics_payload();
    }
    $raw = @file_get_contents($file);
    if ($raw === false) {
        if (is_file($lastGood)) {
            $fallbackRaw = @file_get_contents($lastGood);
            if (is_string($fallbackRaw) && $fallbackRaw !== '') {
                $fallback = nammu_decode_analytics_payload($fallbackRaw);
                if (is_array($fallback)) {
                    return $fallback;
                }
            }
        }
        return nammu_default_analytics_payload();
    }
    $decoded = nammu_decode_analytics_payload($raw);
    if (is_array($decoded)) {
        // Refresca el backup de último estado válido.
        if (!is_file($lastGood) || (@filesize($lastGood) ?: 0) === 0 || (int) (@filemtime($lastGood) ?: 0) < (int) (@filemtime($file) ?: 0)) {
            nammu_atomic_write_file($lastGood, $raw);
        }
        return $decoded;
    }
    // Si analytics.json está corrupto/truncado, intenta recuperar desde last-good.
    if (is_file($lastGood)) {
        $fallbackRaw = @file_get_contents($lastGood);
        if (is_string($fallbackRaw) && $fallbackRaw !== '') {
            $fallback = nammu_decode_analytics_payload($fallbackRaw);
            if (is_array($fallback)) {
                error_log('Analytics recovery: analytics.json invalid JSON, restoring from analytics.last-good.json');
                nammu_atomic_write_file($file, $fallbackRaw);
                return $fallback;
            }
        }
    }
    return nammu_default_analytics_payload();
}

function nammu_detect_referrer_source(string $referer, string $host): array
{
    $referer = trim($referer);
    if ($referer === '') {
        return ['bucket' => 'direct', 'detail' => ''];
    }
    $refHost = parse_url($referer, PHP_URL_HOST);
    $refHost = $refHost ? strtolower($refHost) : '';
    if ($refHost === '') {
        return ['bucket' => 'direct', 'detail' => ''];
    }
    $host = strtolower($host);
    if ($host !== '' && ($refHost === $host || str_ends_with($refHost, '.' . $host))) {
        return ['bucket' => 'direct', 'detail' => ''];
    }
    if ($refHost === 'com.linkedin.android') {
        return ['bucket' => 'social', 'detail' => 'Linkedin'];
    }
    if ($refHost === 'web.telegram.org') {
        return ['bucket' => 'social', 'detail' => 'Telegram'];
    }
    $searchEngines = [
        'google.' => 'Google Search',
        'bing.com' => 'Bing',
        'search.brave.com' => 'Brave Search',
        'brave.com' => 'Brave Search',
        'duckduckgo.com' => 'DuckDuckGo',
        'yahoo.' => 'Yahoo',
        'yandex.' => 'Yandex',
        'baidu.' => 'Baidu',
        'ecosia.org' => 'Ecosia',
        'startpage.com' => 'Startpage',
    ];
    foreach ($searchEngines as $needle => $label) {
        if (str_contains($refHost, $needle)) {
            return ['bucket' => 'search', 'detail' => $label];
        }
    }
    $socialDomains = [
        't.me' => 'Telegram',
        'telegram.me' => 'Telegram',
        'telegram.org' => 'Telegram',
        'facebook.com' => 'Facebook',
        'fb.com' => 'Facebook',
        'instagram.com' => 'Instagram',
        'twitter.com' => 'Twitter/X',
        'x.com' => 'Twitter/X',
        't.co' => 'Twitter/X',
        'bsky.app' => 'Bluesky',
        'go.bsky.app' => 'Bluesky',
        'bsky.social' => 'Bluesky',
        'linkedin.com' => 'Linkedin',
        'pinterest.' => 'Pinterest',
    ];
    foreach ($socialDomains as $needle => $label) {
        if (str_contains($refHost, $needle)) {
            return ['bucket' => 'social', 'detail' => $label];
        }
    }
    $refPath = trim((string) (parse_url($referer, PHP_URL_PATH) ?? ''));
    $fediverseHosts = [
        'maximalismo.red',
        'mastodon.',
        'mstdn.',
        'pleroma.',
        'akkoma.',
        'misskey.',
        'calckey.',
        'firefish.',
        'friendica.',
        'hubzilla.',
        'pixelfed.',
        'peertube.',
        'bookwyrm.',
        'lemmy.',
        'kbin.',
    ];
    foreach ($fediverseHosts as $needle) {
        if (str_contains($refHost, $needle)) {
            return ['bucket' => 'social', 'detail' => 'Fediverso'];
        }
    }
    $fediverseLikeTlds = ['.social', '.masto.host', '.fedihost.io', '.activitypub-troll.cf'];
    foreach ($fediverseLikeTlds as $suffix) {
        if (str_ends_with($refHost, $suffix)) {
            return ['bucket' => 'social', 'detail' => 'Fediverso'];
        }
    }
    if (
        $refPath !== ''
        && (
            preg_match('#^/@[^/]+(?:@[^/]+)?(?:/[^/]+)?$#', $refPath) === 1
            || preg_match('#^/(?:users|@)/[^/]+/statuses/\d+#', $refPath) === 1
            || preg_match('#^/notes/[A-Za-z0-9]+$#', $refPath) === 1
            || preg_match('#^/objects/[A-Za-z0-9._:-]+$#', $refPath) === 1
        )
    ) {
        return ['bucket' => 'social', 'detail' => 'Fediverso'];
    }
    $mailDomains = [
        'mail.google.com',
        'gmail.com',
        'outlook.live.com',
        'outlook.com',
        'hotmail.com',
        'live.com',
        'protection.outlook.com',
        'mail.yahoo.com',
        'yahoo.com',
        'mail.aol.com',
        'aol.com',
        'icloud.com',
        'mail.icloud.com',
        'proton.me',
        'protonmail.com',
        'tutanota.com',
        'mail.com',
        'gmx.',
        'zoho.',
    ];
    foreach ($mailDomains as $needle) {
        if (str_contains($refHost, $needle)) {
            return ['bucket' => 'email', 'detail' => 'Reenvios'];
        }
    }
    if (str_starts_with($refHost, 'www.')) {
        $refHost = substr($refHost, 4);
    }
    return [
        'bucket' => 'other',
        'detail' => $refHost !== '' ? $refHost : 'Sitios web',
        'url' => $referer,
    ];
}

function nammu_normalize_stats_social_detail_label(string $label, string $url = ''): string
{
    $label = trim($label);
    $url = trim($url);
    $lower = strtolower($label);
    $host = strtolower(trim((string) (parse_url($url, PHP_URL_HOST) ?? '')));

    if ($lower === 'linkedin' || $host === 'com.linkedin.android' || str_contains($host, 'linkedin.com')) {
        return 'Linkedin';
    }
    if (
        $lower === 'telegram'
        || $host === 'web.telegram.org'
        || $host === 'telegram.me'
        || $host === 't.me'
        || str_contains($host, 'telegram.org')
    ) {
        return 'Telegram';
    }

    return $label;
}

function nammu_detect_user_agent_source(string $userAgent): array
{
    $userAgent = strtolower(trim($userAgent));
    if ($userAgent === '') {
        return ['bucket' => '', 'detail' => ''];
    }
    $uaSocial = [
        'telegrambot' => 'Telegram',
        'instagram' => 'Instagram',
        'facebook' => 'Facebook',
        'fbav' => 'Facebook',
        'fban' => 'Facebook',
        'twitter' => 'Twitter/X',
        'x.com' => 'Twitter/X',
        'bluesky' => 'Bluesky',
        'bsky' => 'Bluesky',
        'linkedin' => 'Linkedin',
    ];
    foreach ($uaSocial as $needle => $label) {
        if (str_contains($userAgent, $needle)) {
            return ['bucket' => 'social', 'detail' => $label];
        }
    }
    return ['bucket' => '', 'detail' => ''];
}

function nammu_detect_bot_name(string $userAgent): string
{
    $ua = strtolower(trim($userAgent));
    if ($ua === '') {
        return '';
    }
    $bots = [
        'googlebot' => 'Googlebot',
        'bingbot' => 'Bingbot',
        'yandexbot' => 'YandexBot',
        'duckduckbot' => 'DuckDuckBot',
        'baiduspider' => 'Baiduspider',
        'sogou' => 'Sogou',
        'slurp' => 'Yahoo Slurp',
        'facebookexternalhit' => 'Facebook',
        'facebot' => 'Facebook',
        'twitterbot' => 'Twitter/X',
        'pinterest' => 'Pinterest',
        'linkedinbot' => 'LinkedIn',
        'telegrambot' => 'Telegram',
        'instapaper' => 'Instapaper',
        'kobo' => 'Kobo',
        'pocket' => 'Pocket',
        'getpocket' => 'Pocket',
        'wallabag' => 'Wallabag',
        'readability' => 'Readability',
        'adsbot-google' => 'Google AdsBot',
        'applebot' => 'Applebot',
        'petalbot' => 'PetalBot',
        'ahrefsbot' => 'AhrefsBot',
        'semrushbot' => 'SemrushBot',
        'mj12bot' => 'Majestic',
        'dotbot' => 'DotBot',
        'screaming frog seo spider' => 'Screaming Frog',
        'pagespeed' => 'PageSpeed',
        'lighthouse' => 'Lighthouse',
        'chrome-lighthouse' => 'Lighthouse',
        'google-page-speed' => 'PageSpeed',
        'gtmetrix' => 'GTmetrix',
        'pingdom' => 'Pingdom',
        'uptimerobot' => 'UptimeRobot',
        'gptbot' => 'OpenAI',
        'chatgpt-user' => 'ChatGPT',
        'oai-searchbot' => 'OpenAI',
        'openai' => 'OpenAI',
        'claudebot' => 'Claude',
        'anthropic-ai' => 'Claude',
        'anthropic' => 'Claude',
        'deepseekbot' => 'DeepSeek',
        'deepseek' => 'DeepSeek',
        'perplexitybot' => 'Perplexity',
        'perplexity' => 'Perplexity',
        'xai' => 'xAI',
        'grok' => 'Grok',
    ];
    foreach ($bots as $needle => $label) {
        if (str_contains($ua, $needle)) {
            return $label;
        }
    }
    if (preg_match('/\bbot\b/i', $ua)) {
        return 'Bot';
    }
    if (preg_match('/\bcrawl(?:er)?\b/i', $ua)) {
        return 'Crawler';
    }
    if (preg_match('/\bspider\b/i', $ua)) {
        return 'Spider';
    }
    return '';
}

function nammu_is_crawler_user_agent(string $userAgent): bool
{
    return nammu_detect_bot_name($userAgent) !== '';
}

function nammu_record_bot_visit(string $userAgent): void
{
    $botName = nammu_detect_bot_name($userAgent);
    if ($botName === '') {
        return;
    }
    $data = nammu_load_analytics(true);
    $date = date('Y-m-d');
    if (!isset($data['bots']['daily'][$date])) {
        $data['bots']['daily'][$date] = [];
    }
    if (!isset($data['bots']['daily'][$date][$botName])) {
        $data['bots']['daily'][$date][$botName] = ['count' => 0];
    }
    $data['bots']['daily'][$date][$botName]['count'] = (int) ($data['bots']['daily'][$date][$botName]['count'] ?? 0) + 1;
    $data['updated_at'] = time();
    nammu_save_analytics($data);
}

function nammu_save_analytics(array $data): void
{
    $file = nammu_analytics_file_path();
    $lastGood = nammu_analytics_last_good_file_path();
    $dir = dirname($file);
    nammu_ensure_directory($dir, 0775);
    $payload = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($payload === false) {
        return;
    }
    if (nammu_atomic_write_file($file, $payload)) {
        nammu_atomic_write_file($lastGood, $payload);
    }
    nammu_analytics_unlock();
}

function nammu_analytics_touch_visit(array &$data, string $uid, string $date): bool
{
    if (!isset($data['visitors']['daily'][$date])) {
        $data['visitors']['daily'][$date] = ['uids' => []];
    }
    if (!isset($data['visitors']['daily'][$date]['uids'])) {
        $data['visitors']['daily'][$date]['uids'] = [];
    }
    if (isset($data['visitors']['daily'][$date]['uids'][$uid])) {
        return false;
    }
    $data['visitors']['daily'][$date]['uids'][$uid] = 1;
    return true;
}

function nammu_detect_device_type(string $userAgent): string
{
    $ua = strtolower($userAgent);
    if ($ua === '') {
        return 'desktop';
    }
    if (preg_match('/tablet|ipad|playbook|silk|android(?!.*mobile)/i', $ua)) {
        return 'tablet';
    }
    if (preg_match('/mobi|iphone|ipod|android|blackberry|phone|iemobile|opera mini|mobile/i', $ua)) {
        return 'mobile';
    }
    return 'desktop';
}

function nammu_detect_browser(string $userAgent): string
{
    $ua = strtolower($userAgent);
    if ($ua === '') {
        return 'otros';
    }
    if (preg_match('/edg\//', $ua)) {
        return 'edge';
    }
    if (preg_match('/opr\/|opera/', $ua)) {
        return 'opera';
    }
    if (preg_match('/firefox\/|fxios/', $ua)) {
        return 'firefox';
    }
    if (preg_match('/chrome\/|crios|chromium/', $ua) && !preg_match('/edg\//', $ua) && !preg_match('/opr\//', $ua)) {
        return 'chrome';
    }
    if (preg_match('/safari/', $ua) && !preg_match('/chrome|crios|chromium|edg\//', $ua)) {
        return 'safari';
    }
    return 'otros';
}

function nammu_detect_os(string $userAgent): string
{
    $ua = strtolower($userAgent);
    if ($ua === '') {
        return 'otros';
    }
    if (preg_match('/windows nt/', $ua)) {
        return 'windows';
    }
    if (preg_match('/cros/', $ua)) {
        return 'chromeos';
    }
    if (preg_match('/mac os x/', $ua)) {
        return 'macos';
    }
    if (preg_match('/linux/', $ua)) {
        return 'linux';
    }
    return 'otros';
}

function nammu_detect_language(string $acceptLanguage): string
{
    $raw = trim($acceptLanguage);
    if ($raw === '') {
        return '';
    }
    $first = explode(',', $raw)[0] ?? '';
    $first = trim(explode(';', $first)[0] ?? '');
    $first = strtolower($first);
    if ($first === '') {
        return '';
    }
    $parts = explode('-', $first);
    return $parts[0] ?? $first;
}

function nammu_record_platform_visit(array &$data, string $uid, string $date): bool
{
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $device = nammu_detect_device_type($ua);
    $browser = nammu_detect_browser($ua);
    $language = nammu_detect_language($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '');
    $changed = false;

    if (!isset($data['platform']['daily'][$date])) {
        $data['platform']['daily'][$date] = [];
    }
    $bucket = &$data['platform']['daily'][$date];

    $setUid = static function (array &$target, string $value, string $uid) use (&$changed): void {
        if ($value === '') {
            return;
        }
        if (!isset($target[$value])) {
            $target[$value] = ['uids' => []];
        }
        if (!isset($target[$value]['uids'])) {
            $target[$value]['uids'] = [];
        }
        if (!isset($target[$value]['uids'][$uid])) {
            $target[$value]['uids'][$uid] = 1;
            $changed = true;
        }
    };

    if (!isset($bucket['device'])) {
        $bucket['device'] = [];
    }
    $setUid($bucket['device'], $device, $uid);
    if (!isset($bucket['device'])) {
        $bucket['device'] = [];
    }
    foreach (['desktop', 'mobile', 'tablet'] as $fallbackDevice) {
        if (!isset($bucket['device'][$fallbackDevice])) {
            $bucket['device'][$fallbackDevice] = ['uids' => []];
        }
    }

    if (!isset($bucket['browser'])) {
        $bucket['browser'] = [];
    }
    $setUid($bucket['browser'], $browser, $uid);
    if (!isset($bucket['browser'])) {
        $bucket['browser'] = [];
    }
    if (!isset($bucket['browser']['otros'])) {
        $bucket['browser']['otros'] = ['uids' => []];
    }

    if ($language !== '') {
        if (!isset($bucket['language'])) {
            $bucket['language'] = [];
        }
        $setUid($bucket['language'], $language, $uid);
    } else {
        if (!isset($bucket['language'])) {
            $bucket['language'] = [];
        }
        $setUid($bucket['language'], 'otros', $uid);
    }

    if ($device === 'desktop') {
        $os = nammu_detect_os($ua);
        if (!isset($bucket['os'])) {
            $bucket['os'] = [];
        }
        $setUid($bucket['os'], $os, $uid);
        if (!isset($bucket['os']['otros'])) {
            $bucket['os']['otros'] = ['uids' => []];
        }
    }

    return $changed;
}

/**
 * ¿Parece una navegación de un navegador real? Los navegadores modernos mandan Sec-Fetch-Dest: document al abrir
 * una página; los scrapers (aunque falsifiquen el User-Agent) casi nunca. Si no hay cabeceras Sec-Fetch, al menos
 * se exige Accept con text/html y un User-Agent que no sea de rastreador. Sirve para los registros que se hacen
 * en el servidor sin pasar por el beacon (eventos de itinerarios, búsquedas internas).
 */
function nammu_request_looks_like_browser_navigation(): bool
{
    $userAgent = trim((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    if ($userAgent === '' || nammu_is_crawler_user_agent($userAgent)) {
        return false;
    }
    $secFetchDest = strtolower(trim((string) ($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '')));
    $secFetchMode = strtolower(trim((string) ($_SERVER['HTTP_SEC_FETCH_MODE'] ?? '')));
    if ($secFetchDest !== '' || $secFetchMode !== '') {
        return $secFetchDest === 'document' && ($secFetchMode === '' || $secFetchMode === 'navigate');
    }
    $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
    return str_contains($accept, 'text/html') && trim((string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '')) !== '';
}

/**
 * Registra la visita (visitante único del día, plataforma y origen). Desde el beacon se pasan el referer y la
 * query de la página real, porque la petición al endpoint no los lleva.
 */
function nammu_record_visit(?string $referrerOverride = null, ?array $queryOverride = null): void
{
    if (!empty($GLOBALS['nammu_analytics_visit_recorded'])) {
        return;
    }
    $uid = nammu_visitor_hash();
    if ($uid === null) {
        return;
    }
    $data = nammu_load_analytics(true);
    $date = date('Y-m-d');
    $changed = nammu_analytics_touch_visit($data, $uid, $date);
    if (nammu_record_platform_visit($data, $uid, $date)) {
        $changed = true;
    }
    $referrer = $referrerOverride ?? ($_SERVER['HTTP_REFERER'] ?? '');
    $query = $queryOverride ?? $_GET;
    $host = $_SERVER['HTTP_HOST'] ?? '';
    $isSelfReferrer = false;
    if ($referrer !== '') {
        $refHost = parse_url($referrer, PHP_URL_HOST);
        $refHost = $refHost ? strtolower($refHost) : '';
        $hostLower = strtolower($host);
        if ($refHost !== '' && $hostLower !== '' && ($refHost === $hostLower || str_ends_with($refHost, '.' . $hostLower))) {
            $isSelfReferrer = true;
        }
    }
    $utmSource = strtolower(trim((string) ($query['utm_source'] ?? '')));
    $utmMedium = strtolower(trim((string) ($query['utm_medium'] ?? '')));
    $sourceMap = [
        'email' => 'Suscriptores',
        'correo' => 'Suscriptores',
        'mail' => 'Suscriptores',
        'newsletter' => 'Newsletter',
        'avisos' => 'Suscriptores',
        'push' => 'Notificaciones push',
        'webpush' => 'Notificaciones push',
        'push_notification' => 'Notificaciones push',
        'telegram' => 'Telegram',
        't.me' => 'Telegram',
        'tg' => 'Telegram',
        'instagram' => 'Instagram',
        'ig' => 'Instagram',
        'facebook' => 'Facebook',
        'fb' => 'Facebook',
        'facebook.com' => 'Facebook',
        'twitter' => 'Twitter/X',
        'x' => 'Twitter/X',
        't.co' => 'Twitter/X',
        'linkedin' => 'LinkedIn',
        'lnkd' => 'LinkedIn',
        'pinterest' => 'Pinterest',
        'pin' => 'Pinterest',
        'reddit' => 'Reddit',
        'tiktok' => 'TikTok',
        'yt' => 'YouTube',
        'youtube' => 'YouTube',
        'google' => 'Google Search',
        'google_search' => 'Google Search',
        'googleorganic' => 'Google Search',
        'bing' => 'Bing',
        'brave' => 'Brave Search',
        'brave_search' => 'Brave Search',
        'search.brave.com' => 'Brave Search',
        'duckduckgo' => 'DuckDuckGo',
        'ddg' => 'DuckDuckGo',
        'yahoo' => 'Yahoo',
        'yandex' => 'Yandex',
        'baidu' => 'Baidu',
        'ecosia' => 'Ecosia',
        'startpage' => 'Startpage',
        'search' => 'Google Search',
        'organic' => 'Google Search',
    ];
    $utmDetail = '';
    foreach ([$utmSource, $utmMedium] as $utmValue) {
        if ($utmValue === '') {
            continue;
        }
        if (isset($sourceMap[$utmValue])) {
            $utmDetail = $sourceMap[$utmValue];
            break;
        }
    }

    if ($utmDetail !== '') {
        $bucket = 'other';
        if (in_array($utmDetail, ['Suscriptores', 'Newsletter', 'Reenvios'], true)) {
            $bucket = 'email';
        } elseif ($utmDetail === 'Notificaciones push') {
            $bucket = 'push';
        } elseif (in_array($utmDetail, ['Google Search', 'Bing', 'Brave Search', 'DuckDuckGo', 'Yahoo', 'Yandex', 'Baidu', 'Ecosia', 'Startpage'], true)) {
            $bucket = 'search';
        } elseif (in_array($utmDetail, ['Telegram', 'Instagram', 'Facebook', 'Twitter/X', 'LinkedIn', 'Pinterest', 'Reddit', 'TikTok', 'YouTube'], true)) {
            $bucket = 'social';
        }
        $source = ['bucket' => $bucket, 'detail' => $utmDetail];
    } else {
        $source = nammu_detect_referrer_source($referrer, $host);
    }
    if (($source['bucket'] ?? '') === 'direct') {
        $uaSource = nammu_detect_user_agent_source($_SERVER['HTTP_USER_AGENT'] ?? '');
        if (($uaSource['bucket'] ?? '') !== '') {
            $source = $uaSource;
        }
    }
    if (!isset($data['sources']['daily'][$date])) {
        $data['sources']['daily'][$date] = [];
    }
    $bucket = $source['bucket'] ?? 'other';
    $detail = $source['detail'] ?? '';
    $detailUrl = '';
    if ($bucket === 'other') {
        $detailUrl = trim((string) ($source['url'] ?? ''));
    }
    if (!isset($data['sources']['daily'][$date][$bucket]['uids'])) {
        $data['sources']['daily'][$date][$bucket]['uids'] = [];
    }
    if (!isset($data['sources']['daily'][$date][$bucket]['uids'][$uid])) {
        $data['sources']['daily'][$date][$bucket]['uids'][$uid] = 1;
        $changed = true;
    }
    if ($detail !== '' && in_array($bucket, ['search', 'social', 'other', 'email'], true)) {
        if (!isset($data['sources']['daily'][$date][$bucket]['detail'])) {
            $data['sources']['daily'][$date][$bucket]['detail'] = [];
        }
        if (!isset($data['sources']['daily'][$date][$bucket]['detail'][$detail]) || !is_array($data['sources']['daily'][$date][$bucket]['detail'][$detail])) {
            $data['sources']['daily'][$date][$bucket]['detail'][$detail] = [];
        }
        if (!isset($data['sources']['daily'][$date][$bucket]['detail'][$detail]['uids'])) {
            $data['sources']['daily'][$date][$bucket]['detail'][$detail]['uids'] = [];
        }
        if ($detailUrl !== '') {
            $data['sources']['daily'][$date][$bucket]['detail'][$detail]['url'] = $detailUrl;
        }
        if (!isset($data['sources']['daily'][$date][$bucket]['detail'][$detail]['uids'][$uid])) {
            $data['sources']['daily'][$date][$bucket]['detail'][$detail]['uids'][$uid] = 1;
            $changed = true;
        }
    }
    if ($changed) {
        $data['updated_at'] = time();
        nammu_save_analytics($data);
    } else {
        nammu_analytics_unlock();
    }
    $GLOBALS['nammu_analytics_visit_recorded'] = true;
}

/**
 * Las rutas siguen llamando a esta función al pintar la página, pero ya no escribe: deja el descriptor pendiente
 * para que el layout lo firme y el navegador lo devuelva por el beacon. Así sólo cuentan navegadores reales.
 */
function nammu_record_pageview(string $type, string $slug, string $title = ''): void
{
    $GLOBALS['nammu_pending_pageview'] = ['type' => $type, 'slug' => $slug, 'title' => $title];
}

function nammu_record_pageview_now(string $type, string $slug, string $title = ''): void
{
    $uid = nammu_visitor_hash();
    if ($uid === null) {
        return;
    }
    $data = nammu_load_analytics(true);
    $date = date('Y-m-d');
    $changed = nammu_analytics_touch_visit($data, $uid, $date);
    $bucket = $type === 'pages' ? 'pages' : 'posts';
    if (!isset($data['content'][$bucket])) {
        $data['content'][$bucket] = [];
    }
    if (!isset($data['content'][$bucket][$slug])) {
        $data['content'][$bucket][$slug] = [
            'title' => $title,
            'total' => 0,
            'daily' => [],
        ];
    }
    if ($title !== '') {
        $data['content'][$bucket][$slug]['title'] = $title;
    }
    $data['content'][$bucket][$slug]['total'] = (int) ($data['content'][$bucket][$slug]['total'] ?? 0) + 1;
    if (!isset($data['content'][$bucket][$slug]['daily'][$date])) {
        $data['content'][$bucket][$slug]['daily'][$date] = [
            'views' => 0,
            'uids' => [],
        ];
    }
    $dailyEntry = $data['content'][$bucket][$slug]['daily'][$date];
    if (!is_array($dailyEntry)) {
        $dailyEntry = [
            'views' => (int) $dailyEntry,
            'uids' => [],
        ];
    }
    $dailyEntry['views'] = (int) ($dailyEntry['views'] ?? 0) + 1;
    if (!isset($dailyEntry['uids']) || !is_array($dailyEntry['uids'])) {
        $dailyEntry['uids'] = [];
    }
    $dailyEntry['uids'][$uid] = 1;
    $data['content'][$bucket][$slug]['daily'][$date] = $dailyEntry;
    $data['updated_at'] = time();
    nammu_save_analytics($data);
}

function nammu_record_internal_search(string $query): void
{
    if (!nammu_request_looks_like_browser_navigation()) {
        return;
    }
    $uid = nammu_visitor_hash();
    if ($uid === null) {
        return;
    }
    $query = trim($query);
    if ($query === '') {
        return;
    }
    if (function_exists('mb_strtolower')) {
        $query = mb_strtolower($query, 'UTF-8');
    } else {
        $query = strtolower($query);
    }
    $query = preg_replace('/\s+/u', ' ', $query) ?? $query;
    if ($query === '') {
        return;
    }
    if (function_exists('mb_substr')) {
        $query = mb_substr($query, 0, 120, 'UTF-8');
    } else {
        $query = substr($query, 0, 120);
    }
    $data = nammu_load_analytics(true);
    $date = date('Y-m-d');
    $changed = false; // visitantes sólo desde el beacon
    if (!isset($data['searches']['daily'][$date])) {
        $data['searches']['daily'][$date] = [];
    }
    if (!isset($data['searches']['daily'][$date][$query])) {
        $data['searches']['daily'][$date][$query] = [
            'count' => 0,
            'uids' => [],
        ];
    }
    $data['searches']['daily'][$date][$query]['count'] = (int) ($data['searches']['daily'][$date][$query]['count'] ?? 0) + 1;
    $changed = true;
    if (!isset($data['searches']['daily'][$date][$query]['uids']) || !is_array($data['searches']['daily'][$date][$query]['uids'])) {
        $data['searches']['daily'][$date][$query]['uids'] = [];
    }
    if (!isset($data['searches']['daily'][$date][$query]['uids'][$uid])) {
        $data['searches']['daily'][$date][$query]['uids'][$uid] = 1;
        $changed = true;
    }
    if ($changed) {
        $data['updated_at'] = time();
        nammu_save_analytics($data);
    }
}

function nammu_record_itinerary_event(string $slug, string $event): void
{
    if (!nammu_request_looks_like_browser_navigation()) {
        return;
    }
    $uid = nammu_visitor_hash();
    if ($uid === null) {
        return;
    }
    $data = nammu_load_analytics(true);
    $date = date('Y-m-d');
    // Los visitantes únicos sólo los cuenta el beacon (navegadores reales); aquí no se suman: un scraper sin JS
    // que recorra itinerarios inflaba el total de visitantes sin dejar rastro en contenido, fuentes ni plataforma.
    $changed = false;
    if (!isset($data['itineraries']['items'])) {
        $data['itineraries']['items'] = [];
    }
    if (!isset($data['itineraries']['items'][$slug])) {
        $data['itineraries']['items'][$slug] = [
            'started_daily' => [],
            'completed_daily' => [],
        ];
    }
    $bucket = $event === 'complete' ? 'completed_daily' : 'started_daily';
    if (!isset($data['itineraries']['items'][$slug][$bucket][$date])) {
        $data['itineraries']['items'][$slug][$bucket][$date] = ['uids' => []];
    }
    if (!isset($data['itineraries']['items'][$slug][$bucket][$date]['uids'])) {
        $data['itineraries']['items'][$slug][$bucket][$date]['uids'] = [];
    }
    if (!isset($data['itineraries']['items'][$slug][$bucket][$date]['uids'][$uid])) {
        $data['itineraries']['items'][$slug][$bucket][$date]['uids'][$uid] = 1;
        $changed = true;
    }
    if ($changed) {
        $data['updated_at'] = time();
        nammu_save_analytics($data);
    }
}

function nammu_template_settings(): array
{
    $defaults = nammu_default_template_settings();
    $config = nammu_load_config();

    $template = $config['template'] ?? [];
    $fonts = array_merge($defaults['fonts'], $template['fonts'] ?? []);
    $colors = array_merge($defaults['colors'], $template['colors'] ?? []);
    $images = array_merge($defaults['images'], $template['images'] ?? []);
    $footer = $template['footer'] ?? ($defaults['footer'] ?? '');
    $footerNammu = $template['footer_nammu'] ?? ($defaults['footer_nammu'] ?? 'on');
    if (!in_array($footerNammu, ['on', 'off'], true)) {
        $footerNammu = $defaults['footer_nammu'] ?? 'on';
    }
    $footerLogo = $template['footer_logo'] ?? ($defaults['footer_logo'] ?? 'none');
    if (!in_array($footerLogo, ['none', 'top', 'bottom'], true)) {
        $footerLogo = $defaults['footer_logo'] ?? 'none';
    }
    $globalConfig = $template['global'] ?? [];
    $global = array_merge($defaults['global'], $globalConfig);
    $cornerStyle = $global['corners'] ?? $defaults['global']['corners'];
    if (!in_array($cornerStyle, ['rounded', 'square'], true)) {
        $cornerStyle = $defaults['global']['corners'];
    }
    $global['corners'] = $cornerStyle;

    $homeConfig = $template['home'] ?? [];
    $home = array_merge($defaults['home'], $homeConfig);
    $homeContent = $home['content'] ?? $defaults['home']['content'];
    if (!in_array($homeContent, ['blog', 'podcast', 'fediverse', 'itineraries'], true)) {
        $homeContent = $defaults['home']['content'];
    }
    $home['content'] = $homeContent;
    $home['dictionary_intro'] = (string) ($home['dictionary_intro'] ?? '');
    $homeBlocks = $home['blocks'] ?? $defaults['home']['blocks'];
    if (!in_array($homeBlocks, ['boxed', 'flat'], true)) {
        $homeBlocks = $defaults['home']['blocks'];
    }
    $home['blocks'] = $homeBlocks;
    $fullImageMode = $home['full_image_mode'] ?? $defaults['home']['full_image_mode'];
    if (!in_array($fullImageMode, ['natural', 'crop'], true)) {
        $fullImageMode = $defaults['home']['full_image_mode'];
    }
    $home['full_image_mode'] = $fullImageMode;
    $homeHeaderDefaults = $defaults['home']['header'];
    $homeHeader = array_merge($homeHeaderDefaults, $homeConfig['header'] ?? []);
    $headerTypes = ['none', 'graphic', 'text', 'mixed'];
    if (!in_array($homeHeader['type'], $headerTypes, true)) {
        $homeHeader['type'] = $homeHeaderDefaults['type'];
    }
    $headerModes = ['contain', 'cover'];
    if (!in_array($homeHeader['mode'], $headerModes, true)) {
        $homeHeader['mode'] = $homeHeaderDefaults['mode'];
    }
    $textHeaderStyles = ['boxed', 'plain'];
    if (!in_array($homeHeader['text_style'], $textHeaderStyles, true)) {
        $homeHeader['text_style'] = $homeHeaderDefaults['text_style'];
    }
    if (in_array($homeHeader['type'], ['graphic', 'mixed'], true) && trim((string) $homeHeader['image']) === '') {
        $homeHeader['type'] = $homeHeader['type'] === 'mixed' ? 'text' : 'none';
    }
    if ($homeHeader['type'] !== 'graphic' && $homeHeader['type'] !== 'mixed') {
        $homeHeader['image'] = '';
        $homeHeader['mode'] = $homeHeaderDefaults['mode'];
    }
    if ($homeHeader['type'] !== 'text' && $homeHeader['type'] !== 'mixed') {
        $homeHeader['text_style'] = $homeHeaderDefaults['text_style'];
    }
    $home['header'] = $homeHeader;
    $author = $config['site_author'] ?? '';
    $blog = $config['site_name'] ?? '';
    $lang = $config['site_lang'] ?? 'es';
    if (!is_string($lang) || $lang === '') {
        $lang = 'es';
    }

    $fontRequests = [];
    $titleFont = $fonts['title'] ?? '';
    $bodyFont = $fonts['body'] ?? '';
    $noteFont = $fonts['note'] ?? '';
    $codeFont = $fonts['code'] ?? '';
    $quoteFont = $fonts['quote'] ?? '';

    if ($titleFont !== '') {
        $fontRequests[$titleFont] = 'wght@400;700';
    }
    if ($bodyFont !== '') {
        $fontRequests[$bodyFont] = 'wght@400;700';
    }
    if ($noteFont !== '') {
        if (!isset($fontRequests[$noteFont])) {
            $fontRequests[$noteFont] = 'wght@400;700';
        }
    }
    if ($quoteFont !== '') {
        if (!isset($fontRequests[$quoteFont])) {
            $fontRequests[$quoteFont] = 'wght@400;700';
        }
    }
    if ($codeFont !== '') {
        if (!isset($fontRequests[$codeFont])) {
            $fontRequests[$codeFont] = 'wght@400';
        }
    }

    $families = [];
    foreach ($fontRequests as $fontName => $variant) {
        if ($fontName === '' || $fontName === null) {
            continue;
        }
        $family = str_replace(' ', '+', $fontName);
        if ($variant !== '') {
            $family .= ':' . $variant;
        }
        $families[] = $family;
    }

    $fontUrl = null;
    if (!empty($families)) {
        $fontUrl = 'https://fonts.googleapis.com/css2?family=' . implode('&family=', $families) . '&display=swap';
    }

    $searchDefaults = $defaults['search'] ?? [
        'mode' => 'none',
        'position' => 'title',
        'floating' => 'off',
        'fediverse_floating_cta' => 'on',
    ];
    $searchConfig = array_merge($searchDefaults, $template['search'] ?? []);
    if (!in_array($searchConfig['mode'], ['none', 'home', 'single', 'both'], true)) {
        $searchConfig['mode'] = $searchDefaults['mode'];
    }
    if (!in_array($searchConfig['position'], ['title', 'footer'], true)) {
        $searchConfig['position'] = $searchDefaults['position'];
    }
    if (!in_array($searchConfig['floating'], ['off', 'on'], true)) {
        $searchConfig['floating'] = $searchDefaults['floating'];
    }
    if (!in_array($searchConfig['fediverse_floating_cta'], ['off', 'on'], true)) {
        $searchConfig['fediverse_floating_cta'] = $searchDefaults['fediverse_floating_cta'];
    }
    $subscriptionDefaults = $defaults['subscription'] ?? [
        'mode' => 'none',
        'position' => 'footer',
        'floating' => 'off',
    ];
    $subscriptionConfig = array_merge($subscriptionDefaults, $template['subscription'] ?? []);
    if (!in_array($subscriptionConfig['mode'], ['none', 'home', 'single', 'both'], true)) {
        $subscriptionConfig['mode'] = $subscriptionDefaults['mode'];
    }
    if (!in_array($subscriptionConfig['position'], ['title', 'footer'], true)) {
        $subscriptionConfig['position'] = $subscriptionDefaults['position'];
    }
    if (!in_array($subscriptionConfig['floating'], ['off', 'on'], true)) {
        $subscriptionConfig['floating'] = $subscriptionDefaults['floating'];
    }
    $entryDefaults = $defaults['entry']['toc'] ?? ['auto' => 'off', 'min_headings' => 3];
    $entryTemplateConfig = $template['entry']['toc'] ?? [];
    $entryAuto = $entryTemplateConfig['auto'] ?? $entryDefaults['auto'];
    if (!in_array($entryAuto, ['on', 'off'], true)) {
        $entryAuto = $entryDefaults['auto'];
    }
    $entryMin = (int) ($entryTemplateConfig['min_headings'] ?? $entryDefaults['min_headings']);
    if (!in_array($entryMin, [2, 3, 4], true)) {
        $entryMin = $entryDefaults['min_headings'];
    }
    $entryConfig = [
        'toc' => [
            'auto' => $entryAuto,
            'min_headings' => $entryMin,
        ],
    ];

    return [
        'fonts' => $fonts,
        'colors' => $colors,
        'images' => $images,
        'fontUrl' => $fontUrl,
        'footer' => $footer,
        'footer_logo' => $footerLogo,
        'footer_nammu' => $footerNammu,
        'global' => $global,
        'corners' => $cornerStyle,
        'home' => $home,
        'author' => $author,
        'blog' => $blog,
        'lang' => $lang,
        'search' => $searchConfig,
        'subscription' => $subscriptionConfig,
        'entry' => $entryConfig,
    ];
}

function nammu_default_template_settings(): array
{
    return [
        'fonts' => [
            'title' => 'Gabarito',
            'body' => 'Roboto',
            'note' => 'Roboto',
            'code' => 'VT323',
            'quote' => 'Castoro',
        ],
        'colors' => [
            'h1' => '#1b8eed',
            'h2' => '#ea2f28',
            'h3' => '#1b1b1b',
            'intro' => '#f6f6f6',
            'text' => '#222222',
            'background' => '#ffffff',
            'highlight' => '#f3f6f9',
            'accent' => '#0a4c8a',
            'brand' => '#1b1b1b',
            'code_background' => '#000000',
            'code_text' => '#90ee90',
        ],
        'footer' => '',
        'footer_logo' => 'top',
        'footer_nammu' => 'on',
        'images' => [
            'logo' => '',
        ],
        'global' => [
            'corners' => 'rounded',
        ],
        'home' => [
            'content' => 'blog',
            'columns' => 2,
            'per_page' => 'all',
            'card_style' => 'full',
            'blocks' => 'boxed',
            'full_image_mode' => 'natural',
            'dictionary_intro' => '',
            'header_buttons' => 'none',
            'header' => [
                'type' => 'none',
                'image' => '',
                'mode' => 'contain',
                'text_style' => 'boxed',
                'order' => 'image-text',
            ],
        ],
        'search' => [
            'mode' => 'single',
            'position' => 'footer',
            'floating' => 'off',
            'fediverse_floating_cta' => 'on',
        ],
        'subscription' => [
            'mode' => 'none',
            'position' => 'footer',
            'floating' => 'off',
        ],
        'entry' => [
            'toc' => [
                'auto' => 'off',
                'min_headings' => 3,
            ],
        ],
    ];
}

function nammu_load_config(): array
{
    $configFile = __DIR__ . '/../config/config.yml';
    if (!is_file($configFile)) {
        return [];
    }

    if (function_exists('yaml_parse_file')) {
        $parsed = @yaml_parse_file($configFile);
        return is_array($parsed) ? $parsed : [];
    }

    $contents = file_get_contents($configFile);
    if ($contents === false) {
        return [];
    }

    return nammu_simple_yaml_parse($contents);
}

function nammu_simple_yaml_parse(string $yaml): array
{
    $lines = preg_split("/\r?\n/", $yaml);
    $result = [];
    $stack = [&$result];
    $indentStack = [0];

    foreach ($lines as $line) {
        if ($line === '' || trim($line) === '' || preg_match('/^\s*#/', $line)) {
            continue;
        }
        $indent = strlen($line) - strlen(ltrim($line, ' '));
        $trimmed = trim($line);
        if (!str_contains($trimmed, ':')) {
            continue;
        }
        [$rawKey, $rawValue] = explode(':', $trimmed, 2);
        $key = trim($rawKey);
        $value = ltrim($rawValue, " \t");

        while ($indent < end($indentStack)) {
            array_pop($stack);
            array_pop($indentStack);
        }

        $current = &$stack[count($stack) - 1];

        if ($value === '') {
            if (!isset($current[$key]) || !is_array($current[$key])) {
                $current[$key] = [];
            }
            $stack[] = &$current[$key];
            $indentStack[] = $indent + 2;
            continue;
        }

        $current[$key] = nammu_simple_yaml_unescape($value);
    }

    return $result;
}

function nammu_simple_yaml_unescape(string $value): string
{
    $value = trim($value);
    if ($value === "''" || $value === '""') {
        return '';
    }
    if ($value !== '' && substr($value, -1) === $value[0]) {
        if ($value[0] === '"') {
            $inner = substr($value, 1, -1);
            $decoded = stripcslashes($inner);
            return str_replace('\\n', "\n", $decoded);
        }
        if ($value[0] === "'") {
            $inner = substr($value, 1, -1);
            $decoded = str_replace("''", "'", $inner);
            return str_replace('\\n', "\n", $decoded);
        }
    }
    return str_replace('\\n', "\n", $value);
}

function nammu_social_settings(): array
{
    $config = nammu_load_config();
    $defaults = [
        'default_description' => '',
        'home_image' => '',
        'podcast_image' => '',
        'podcast_category' => 'Technology',
        'twitter' => '',
        'linkedin' => '',
        'facebook_app_id' => '',
    ];

    $social = array_merge($defaults, $config['social'] ?? []);

    if ($social['home_image'] !== '') {
        $social['home_image'] = nammu_resolve_asset($social['home_image'], '');
    }
    if ($social['podcast_image'] !== '') {
        $social['podcast_image'] = nammu_resolve_asset($social['podcast_image'], '');
    }

    return $social;
}

function nammu_ads_settings(): array
{
    $config = nammu_load_config();
    $defaults = [
        'enabled' => 'off',
        'scope' => 'home',
        'text' => '',
        'image' => '',
        'link' => '',
        'link_label' => '',
        'push_enabled' => 'off',
        'push_posts' => 'off',
        'push_itineraries' => 'off',
    ];
    $ads = array_merge($defaults, $config['ads'] ?? []);
    if (!in_array($ads['scope'], ['home', 'all'], true)) {
        $ads['scope'] = $defaults['scope'];
    }
    return $ads;
}

function nammu_postal_icon_svg(): string
{
    return '<svg width="24" height="24" viewBox="0 0 297 297" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><path fill="currentColor" d="M149.999,162.915v120.952c0,7.253,5.74,13.133,12.993,13.133c7.253,0,12.993-5.88,12.993-13.133V162.915h100.813c7.253,0,13.128-6.401,13.128-13.654V74.254c0-19.599-7.78-38.348-21.912-52.364C253.934,7.926,235.386,0,215.783,0H80.675C40.091,0,7.074,33.626,7.074,74.026v75.236c0,7.253,5.88,13.654,13.133,13.654H149.999z M33.06,135.929V74.026c0-25.918,21.376-47.003,47.476-47.003c26.1,0,47.474,21.188,47.474,47.231v61.675H33.06z M263.94,135.929H154.997V74.254c0-18.05-7.285-35.274-18.135-48.267h78.922c25.955,0,48.156,22.51,48.156,48.267V135.929z"/><path fill="currentColor" d="M80.036,58.311c-7.253,0-12.993,5.88-12.993,13.133v1.052c0,7.253,5.74,13.133,12.993,13.133c7.253,0,12.993-5.88,12.993-13.133v-1.052C93.029,64.19,87.289,58.311,80.036,58.311z"/></svg>';
}

function nammu_push_vapid_file(): string
{
    return dirname(__DIR__) . '/config/push-vapid.json';
}

function nammu_push_subscriptions_file(): string
{
    return dirname(__DIR__) . '/config/push-subscriptions.json';
}

function nammu_push_queue_file(): string
{
    return dirname(__DIR__) . '/config/push-queue.json';
}

function nammu_base64url_encode(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function nammu_base64url_decode(string $data): string
{
    $padded = strtr($data, '-_', '+/');
    $padding = strlen($padded) % 4;
    if ($padding > 0) {
        $padded .= str_repeat('=', 4 - $padding);
    }
    $decoded = base64_decode($padded, true);
    return $decoded === false ? '' : $decoded;
}

function nammu_ensure_push_vapid_keys(): array
{
    $file = nammu_push_vapid_file();
    if (is_file($file)) {
        $decoded = json_decode((string) file_get_contents($file), true);
        if (is_array($decoded) && !empty($decoded['public_key'])) {
            return $decoded;
        }
    }

    if (!function_exists('openssl_pkey_new')) {
        return [];
    }

    $resource = openssl_pkey_new([
        'private_key_type' => OPENSSL_KEYTYPE_EC,
        'curve_name' => 'prime256v1',
    ]);
    if ($resource === false) {
        return [];
    }

    $privatePem = '';
    openssl_pkey_export($resource, $privatePem);
    $details = openssl_pkey_get_details($resource);
    $ec = $details['ec'] ?? null;
    if (!is_array($ec) || empty($ec['x']) || empty($ec['y'])) {
        return [];
    }

    $publicRaw = "\x04" . $ec['x'] . $ec['y'];
    $publicKey = nammu_base64url_encode($publicRaw);
    $privateKey = isset($ec['d']) ? nammu_base64url_encode($ec['d']) : '';
    $payload = [
        'public_key' => $publicKey,
        'private_key' => $privateKey,
        'private_key_pem' => $privatePem,
        'created_at' => date('c'),
    ];

    $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if (is_string($json)) {
        nammu_atomic_write_file($file, $json);
    }

    return $payload;
}

function nammu_push_public_key(): string
{
    $keys = nammu_ensure_push_vapid_keys();
    return is_array($keys) ? (string) ($keys['public_key'] ?? '') : '';
}

function nammu_load_push_subscriptions(): array
{
    $file = nammu_push_subscriptions_file();
    if (!is_file($file)) {
        return [];
    }
    $decoded = json_decode((string) file_get_contents($file), true);
    return is_array($decoded) ? $decoded : [];
}

function nammu_load_push_queue(): array
{
    $file = nammu_push_queue_file();
    if (!is_file($file)) {
        return [];
    }
    $decoded = json_decode((string) file_get_contents($file), true);
    return is_array($decoded) ? $decoded : [];
}

function nammu_push_queue_count(): int
{
    return count(nammu_load_push_queue());
}

function nammu_push_subscriber_count(): int
{
    return count(nammu_load_push_subscriptions());
}

function nammu_push_dependencies_status(): array
{
    $hasWebPush = class_exists('\\Minishlink\\WebPush\\WebPush');
    $hasOpenssl = function_exists('openssl_pkey_new');
    $ok = $hasWebPush && $hasOpenssl;
    $message = '';
    if (!$hasWebPush) {
        $message = 'Faltan dependencias de Web Push (composer).';
    } elseif (!$hasOpenssl) {
        $message = 'Falta la extensión OpenSSL de PHP.';
    }
    return [
        'ok' => $ok,
        'has_webpush' => $hasWebPush,
        'has_openssl' => $hasOpenssl,
        'message' => $message,
    ];
}

function nammu_enqueue_push_notification(array $payload): void
{
    if (empty($payload['title']) || empty($payload['url'])) {
        return;
    }
    $queue = nammu_load_push_queue();
    $queue[] = [
        'title' => (string) $payload['title'],
        'body' => (string) ($payload['body'] ?? ''),
        'url' => (string) $payload['url'],
        'icon' => (string) ($payload['icon'] ?? ''),
        'badge' => (string) ($payload['badge'] ?? ''),
        'created_at' => date('c'),
    ];
    $file = nammu_push_queue_file();
    $json = json_encode($queue, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if (is_string($json)) {
        nammu_atomic_write_file($file, $json);
    }
}

function nammu_save_push_subscriptions(array $subscriptions): void
{
    $file = nammu_push_subscriptions_file();
    $json = json_encode($subscriptions, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if (is_string($json)) {
        nammu_atomic_write_file($file, $json);
    }
}

function nammu_store_push_subscription(array $subscription): bool
{
    $endpoint = trim((string) ($subscription['endpoint'] ?? ''));
    $keys = $subscription['keys'] ?? [];
    if (!is_array($keys)) {
        $keys = [];
    }
    $p256dh = trim((string) ($keys['p256dh'] ?? ($subscription['p256dh'] ?? '')));
    $auth = trim((string) ($keys['auth'] ?? ($subscription['auth'] ?? '')));
    if ($endpoint === '' || $p256dh === '' || $auth === '') {
        return false;
    }
    $subscriptions = nammu_load_push_subscriptions();
    $id = hash('sha256', $endpoint);
    $subscriptions[$id] = [
        'endpoint' => $endpoint,
        'keys' => [
            'p256dh' => $p256dh,
            'auth' => $auth,
        ],
        'updated_at' => date('c'),
    ];
    nammu_save_push_subscriptions($subscriptions);
    return true;
}

function nammu_webpush_client(): ?object
{
    if (!class_exists('\\Minishlink\\WebPush\\WebPush')) {
        return null;
    }
    $keys = nammu_ensure_push_vapid_keys();
    $publicKey = trim((string) ($keys['public_key'] ?? ''));
    $privateKey = trim((string) ($keys['private_key'] ?? ''));
    if ($privateKey === '' && !empty($keys['private_key_pem'])) {
        $privateKey = (string) $keys['private_key_pem'];
    }
    if ($publicKey === '' || $privateKey === '') {
        return null;
    }
    $config = nammu_load_config();
    $subject = $config['site_url'] ?? '';
    if (!is_string($subject) || $subject === '') {
        $subject = nammu_base_url();
    }
    if (!is_string($subject) || $subject === '') {
        $subject = 'mailto:admin@localhost';
    }
    $auth = [
        'VAPID' => [
            'subject' => $subject,
            'publicKey' => $publicKey,
            'privateKey' => $privateKey,
        ],
    ];

    return new \Minishlink\WebPush\WebPush($auth);
}

function nammu_send_push_notification(array $payload): array
{
    $client = nammu_webpush_client();
    if ($client === null) {
        return ['sent' => 0, 'failed' => 0, 'skipped' => true];
    }
    $subscriptions = nammu_load_push_subscriptions();
    if (empty($subscriptions)) {
        return ['sent' => 0, 'failed' => 0, 'skipped' => true];
    }

    $title = trim((string) ($payload['title'] ?? ''));
    if ($title === '') {
        return ['sent' => 0, 'failed' => 0, 'skipped' => true];
    }
    $baseUrl = nammu_base_url();
    $url = (string) ($payload['url'] ?? '');
    if ($url !== '' && !preg_match('#^https?://#i', $url)) {
        $url = rtrim($baseUrl, '/') . '/' . ltrim($url, '/');
    }
    $icon = (string) ($payload['icon'] ?? '');
    if ($icon !== '' && !preg_match('#^https?://#i', $icon)) {
        $icon = rtrim($baseUrl, '/') . '/' . ltrim($icon, '/');
    }
    if ($icon === '') {
        $icon = rtrim($baseUrl, '/') . '/nammu.png';
    }
    $body = (string) ($payload['body'] ?? '');
    $data = [
        'title' => $title,
        'body' => $body,
        'url' => $url !== '' ? $url : ($baseUrl !== '' ? $baseUrl : '/'),
        'icon' => $icon,
        'badge' => $icon,
    ];
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $sent = 0;
    $failed = 0;
    $removed = 0;
    $toRemove = [];

    foreach ($subscriptions as $id => $subscriptionData) {
        $endpoint = (string) ($subscriptionData['endpoint'] ?? '');
        $keys = $subscriptionData['keys'] ?? [];
        $p256dh = (string) ($keys['p256dh'] ?? '');
        $auth = (string) ($keys['auth'] ?? '');
        if ($endpoint === '' || $p256dh === '' || $auth === '') {
            continue;
        }
        $subscription = \Minishlink\WebPush\Subscription::create([
            'endpoint' => $endpoint,
            'keys' => [
                'p256dh' => $p256dh,
                'auth' => $auth,
            ],
        ]);
        $report = $client->sendOneNotification($subscription, $json);
        if ($report->isSuccess()) {
            $sent++;
            continue;
        }
        $failed++;
        $response = $report->getResponse();
        $status = $response ? $response->getStatusCode() : 0;
        if ($status === 404 || $status === 410) {
            $toRemove[] = $id;
        }
    }

    if (!empty($toRemove)) {
        foreach ($toRemove as $id) {
            unset($subscriptions[$id]);
            $removed++;
        }
        nammu_save_push_subscriptions($subscriptions);
    }

    return ['sent' => $sent, 'failed' => $failed, 'removed' => $removed];
}

function nammu_dispatch_push_queue(): array
{
    $queue = nammu_load_push_queue();
    if (empty($queue)) {
        return ['sent' => 0, 'failed' => 0, 'skipped' => true];
    }
    $summary = ['sent' => 0, 'failed' => 0, 'skipped' => false];
    foreach ($queue as $payload) {
        $result = nammu_send_push_notification(is_array($payload) ? $payload : []);
        $summary['sent'] += (int) ($result['sent'] ?? 0);
        $summary['failed'] += (int) ($result['failed'] ?? 0);
        if (!empty($result['skipped'])) {
            $summary['skipped'] = true;
        }
    }
    if (empty($summary['skipped'])) {
        $file = nammu_push_queue_file();
        nammu_atomic_write_file($file, json_encode([], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }
    return $summary;
}

function nammu_remove_push_subscription(string $endpoint): void
{
    $endpoint = trim($endpoint);
    if ($endpoint === '') {
        return;
    }
    $subscriptions = nammu_load_push_subscriptions();
    $id = hash('sha256', $endpoint);
    if (isset($subscriptions[$id])) {
        unset($subscriptions[$id]);
        nammu_save_push_subscriptions($subscriptions);
    }
}

function nammu_fediverse_symbol_svg(int $size = 20): string
{
    $size = max(12, $size);
    return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 25 25" aria-hidden="true" xmlns="http://www.w3.org/2000/svg"><rect width="25" height="25" x="0" y="0" rx="12.791245" ry="12.791245" fill="var(--nammu-fediverse-bg, currentColor)"/><path fill="var(--nammu-fediverse-fg, #ffffff)" fill-opacity="0.87" d="M11.92247 3.81369v.48511l.19972 3.16462-2.64135-1.75469-.42024-.24255-.57754 1.00031.42023.24255 2.84023 1.40952-2.84023 1.40994-.42023.24255.57754 1.00032.42024-.24255 2.64135-1.75511-.19972 3.16504v.48468h1.15508v-.48468l-.1993-3.16504 2.64136 1.75511.4198.24255.57755-1.00032-.42023-.24255-2.84023-1.40994 2.84023-1.40994.42023-.24213-.57755-1.00031-.4198.24255-2.64136 1.75469.1993-3.16462v-.48511zm-4.17342 7.22864v.4851l.19972 3.16505-2.64136-1.75554-.42022-.24255-.57754 1.00032.42022.24255 2.84065 1.40994-2.84065 1.40994-.42022.24255.57754.99989.42022-.24213 2.64136-1.75553-.19972 3.16504v.48511h1.15509v-.48511l-.1993-3.16462 2.64135 1.75511.4198.24213.57755-.99989-.4198-.24255-2.84066-1.40994 2.84066-1.40994.4198-.24255-.57755-1.00032-.4198.24255-2.64135 1.75511.1993-3.16462v-.4851zm8.34683 0v.4851l.19973 3.16505-2.64136-1.75554-.42022-.24255-.57755 1.00032.42023.24255 2.84023 1.40994-2.84023 1.40994-.42023.24255.57755.99989.42022-.24213 2.64136-1.75553-.19973 3.16504v.48511h1.15509v-.48511l-.1993-3.16462 2.64136 1.75511.4198.24213.57754-.99989-.42022-.24255-2.84066-1.40994 2.84066-1.40994.42022-.24255-.57754-1.00032-.4198.24255-2.64136 1.75511.1993-3.16462v-.4851z"/></svg>';
}

function nammu_fediverse_glyph_svg(int $size = 20): string
{
    $size = max(12, $size);
    return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 25 25" aria-hidden="true" xmlns="http://www.w3.org/2000/svg"><path fill="currentColor" fill-opacity="0.92" d="M11.92247 3.81369v.48511l.19972 3.16462-2.64135-1.75469-.42024-.24255-.57754 1.00031.42023.24255 2.84023 1.40952-2.84023 1.40994-.42023.24255.57754 1.00032.42024-.24255 2.64135-1.75511-.19972 3.16504v.48468h1.15508v-.48468l-.1993-3.16504 2.64136 1.75511.4198.24255.57755-1.00032-.42023-.24255-2.84023-1.40994 2.84023-1.40994.42023-.24213-.57755-1.00031-.4198.24255-2.64136 1.75469.1993-3.16462v-.48511zm-4.17342 7.22864v.4851l.19972 3.16505-2.64136-1.75554-.42022-.24255-.57754 1.00032.42022.24255 2.84065 1.40994-2.84065 1.40994-.42022.24255.57754.99989.42022-.24213 2.64136-1.75553-.19972 3.16504v.48511h1.15509v-.48511l-.1993-3.16462 2.64135 1.75511.4198.24213.57755-.99989-.4198-.24255-2.84066-1.40994 2.84066-1.40994.4198-.24255-.57755-1.00032-.4198.24255-2.64135 1.75511.1993-3.16462v-.4851zm8.34683 0v.4851l.19973 3.16505-2.64136-1.75554-.42022-.24255-.57755 1.00032.42023.24255 2.84023 1.40994-2.84023 1.40994-.42023.24255.57755.99989.42022-.24213 2.64136-1.75553-.19973 3.16504v.48511h1.15509v-.48511l-.1993-3.16462 2.64136 1.75511.4198.24213.57754-.99989-.42022-.24255-2.84066-1.40994 2.84066-1.40994.42022-.24255-.57754-1.00032-.4198.24255-2.64136 1.75511.1993-3.16462v-.4851z"/></svg>';
}

function nammu_footer_icon_svgs(): array
{
    return [
        'telegram' => '<svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" xmlns="http://www.w3.org/2000/svg"><path fill="currentColor" d="M21.7 5.2a1 1 0 0 0-1.1-.1L3.5 12.1a1 1 0 0 0 .1 1.9l4.7 1.7 1.9 5.1a1 1 0 0 0 1.7.3l2.8-3.2 4.6 3.4a1 1 0 0 0 1.6-.6l2-12.4a1 1 0 0 0-.2-0.7zM9.5 14.8l8-6.4-6.2 7.6-.2 2.8-1.2-3.1-3.5-1.3 11.7-4.6-10.6 5z"/></svg>',
        'facebook' => '<svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" xmlns="http://www.w3.org/2000/svg"><path fill="currentColor" d="M14 8h3V5h-3c-2.2 0-4 1.8-4 4v3H7v3h3v7h3v-7h3l1-3h-4V9c0-.6.4-1 1-1z"/></svg>',
        'instagram' => '<svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" xmlns="http://www.w3.org/2000/svg"><path fill="currentColor" d="M7.5 2h9A5.5 5.5 0 0 1 22 7.5v9a5.5 5.5 0 0 1-5.5 5.5h-9A5.5 5.5 0 0 1 2 16.5v-9A5.5 5.5 0 0 1 7.5 2zm0 2A3.5 3.5 0 0 0 4 7.5v9A3.5 3.5 0 0 0 7.5 20h9a3.5 3.5 0 0 0 3.5-3.5v-9A3.5 3.5 0 0 0 16.5 4zm9.75 1.5a1.25 1.25 0 1 1 0 2.5 1.25 1.25 0 0 1 0-2.5zM12 7a5 5 0 1 1 0 10 5 5 0 0 1 0-10zm0 2a3 3 0 1 0 0 6 3 3 0 0 0 0-6z"/></svg>',
        'twitter' => '<svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" xmlns="http://www.w3.org/2000/svg"><path fill="currentColor" d="M4 4h3.7l4.3 5.2L17 4h3l-6.4 7.4L20 20h-3.7l-4.8-5.9L6.2 20H3l6.9-7.9L4 4z"/></svg>',
        'linkedin' => '<svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" xmlns="http://www.w3.org/2000/svg"><path fill="currentColor" d="M6.5 9H3.5v11h3zm-1.5-6a1.75 1.75 0 1 0 0 3.5A1.75 1.75 0 0 0 5 3zm4 6h2.9v1.5h.1c.4-.8 1.5-1.7 3.2-1.7 3.4 0 4 2.2 4 5.2V20h-3v-5.1c0-1.2 0-2.8-1.7-2.8s-2 1.3-2 2.7V20h-3V9z"/></svg>',
        'bluesky' => '<svg width="20" height="20" viewBox="0 0 600 600" aria-hidden="true" xmlns="http://www.w3.org/2000/svg"><path d="m135.72 44.03c66.496 49.921 138.02 151.14 164.28 205.46 26.262-54.316 97.782-155.54 164.28-205.46 47.98-36.021 125.72-63.892 125.72 24.795 0 17.712-10.155 148.79-16.111 170.07-20.703 73.984-96.144 92.854-163.25 81.433 117.3 19.964 147.14 86.092 82.697 152.22-122.39 125.59-175.91-31.511-189.63-71.766-2.514-7.3797-3.6904-10.832-3.7077-7.8964-0.0174-2.9357-1.1937 0.51669-3.7077 7.8964-13.714 40.255-67.233 197.36-189.63 71.766-64.444-66.128-34.605-132.26 82.697-152.22-67.108 11.421-142.55-7.4491-163.25-81.433-5.9562-21.282-16.111-152.36-16.111-170.07 0-88.687 77.742-60.816 125.72-24.795z" fill="currentColor"/></svg>',
        'fediverse' => nammu_fediverse_symbol_svg(20),
        'email' => '<svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" xmlns="http://www.w3.org/2000/svg"><path fill="currentColor" d="M4 6h16a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2zm0 2v.3l8 5.2 8-5.2V8H4z"/></svg>',
        'postal' => nammu_postal_icon_svg(),
        'rss' => '<svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" xmlns="http://www.w3.org/2000/svg"><path fill="currentColor" d="M6 18a2 2 0 1 1 0-4 2 2 0 0 1 0 4zm-2-8v-3a11 11 0 0 1 11 11h-3a8 8 0 0 0-8-8zm0-6V1a17 17 0 0 1 17 17h-3a14 14 0 0 0-14-14z"/></svg>',
        'spotify' => '<svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" xmlns="http://www.w3.org/2000/svg"><path fill="currentColor" d="M12 0C5.4 0 0 5.4 0 12s5.4 12 12 12 12-5.4 12-12S18.66 0 12 0zm5.521 17.34c-.24.359-.66.48-1.021.24-2.82-1.74-6.36-2.101-10.561-1.141-.418.122-.779-.179-.899-.539-.12-.421.18-.78.54-.9 4.56-1.021 8.52-.6 11.64 1.32.42.18.479.659.301 1.02zm1.44-3.3c-.301.42-.841.6-1.262.3-3.239-1.98-8.159-2.58-11.939-1.38-.479.12-1.02-.12-1.14-.6-.12-.48.12-1.021.6-1.141C9.6 9.9 15 10.561 18.72 12.84c.361.181.54.78.241 1.2zm.12-3.36C15.24 8.4 8.82 8.16 5.16 9.301c-.6.179-1.2-.181-1.38-.721-.18-.601.18-1.2.72-1.381 4.26-1.26 11.28-1.02 15.721 1.621.539.3.719 1.02.419 1.56-.299.421-1.02.599-1.559.3z"/></svg>',
        'ivoox' => '<svg width="20" height="20" viewBox="0 0 413 413.01" aria-hidden="true" xmlns="http://www.w3.org/2000/svg"><path fill="currentColor" d="M332.01 0H80.99C36.26 0 0 36.26 0 80.99V332.01C0 376.74 36.26 413.01 80.99 413.01H332.01C376.74 413.01 413 376.74 413 332.01V80.99C413 36.26 376.74 0 332.01 0ZM174.29 56.67C177.36 52.07 181.65 48.48 187.17 45.89C192.7 43.3 199.14 42 206.5 42C213.86 42 220.3 43.3 225.82 45.89C231.34 48.48 235.64 52.07 238.71 56.67C241.77 61.27 243.31 66.68 243.31 72.88C243.31 79.08 241.77 84.28 238.71 88.88C235.64 93.48 231.34 97.08 225.82 99.67C220.3 102.26 213.86 103.55 206.5 103.55C199.14 103.55 192.7 102.26 187.17 99.67C181.65 97.08 177.36 93.47 174.29 88.83C171.22 84.2 169.69 78.85 169.69 72.78C169.69 66.71 171.22 61.27 174.29 56.67ZM282.42 230.32C304.12 240.5 320.99 254.69 333.04 272.9C344.59 290.35 350.58 310.38 351.07 332.99H276.32C275.93 320.62 273.17 309.95 267.96 301.02C262.34 291.38 254.3 283.95 243.86 278.73C233.42 273.51 220.96 270.89 206.5 270.89C192.04 270.89 179.25 273.51 168.94 278.73C158.63 283.95 150.66 291.45 145.04 301.23C139.84 310.26 137.07 320.86 136.68 332.99H61.92C62.34 310.22 68.35 290.12 79.96 272.71C92.01 254.63 108.89 240.5 130.57 230.32C142.33 224.81 155.16 220.8 169.05 218.27C155.16 215.75 142.33 211.74 130.57 206.23C108.88 196.05 92.01 181.86 79.96 163.64C68.41 146.2 62.42 126.17 61.93 103.55H136.68C137.07 115.93 139.83 126.6 145.04 135.53C150.66 145.17 158.69 152.59 169.14 157.82C179.58 163.04 192.04 165.65 206.5 165.65C220.96 165.65 233.74 163.04 244.06 157.82C254.36 152.59 262.34 145.1 267.96 135.32C273.16 126.29 275.92 115.69 276.32 103.55H351.07C350.65 126.33 344.65 146.42 333.04 163.84C320.99 181.92 304.11 196.05 282.42 206.23C270.66 211.74 257.83 215.75 243.95 218.27C257.83 220.8 270.66 224.81 282.42 230.32Z"/></svg>',
        'apple' => '<svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" xmlns="http://www.w3.org/2000/svg"><path fill="currentColor" d="M5.34 0A5.328 5.328 0 000 5.34v13.32A5.328 5.328 0 005.34 24h13.32A5.328 5.328 0 0024 18.66V5.34A5.328 5.328 0 0018.66 0zm6.525 2.568c2.336 0 4.448.902 6.056 2.587 1.224 1.272 1.912 2.619 2.264 4.392.12.59.12 2.2.007 2.864a8.506 8.506 0 01-3.24 5.296c-.608.46-2.096 1.261-2.336 1.261-.088 0-.096-.091-.056-.46.072-.592.144-.715.48-.856.536-.224 1.448-.874 2.008-1.435a7.644 7.644 0 002.008-3.536c.208-.824.184-2.656-.048-3.504-.728-2.696-2.928-4.792-5.624-5.352-.784-.16-2.208-.16-3 0-2.728.56-4.984 2.76-5.672 5.528-.184.752-.184 2.584 0 3.336.456 1.832 1.64 3.512 3.192 4.512.304.2.672.408.824.472.336.144.408.264.472.856.04.36.03.464-.056.464-.056 0-.464-.176-.896-.384l-.04-.03c-2.472-1.216-4.056-3.274-4.632-6.012-.144-.706-.168-2.392-.03-3.04.36-1.74 1.048-3.1 2.192-4.304 1.648-1.737 3.768-2.656 6.128-2.656zm.134 2.81c.409.004.803.04 1.106.106 2.784.62 4.76 3.408 4.376 6.174-.152 1.114-.536 2.03-1.216 2.88-.336.43-1.152 1.15-1.296 1.15-.023 0-.048-.272-.048-.603v-.605l.416-.496c1.568-1.878 1.456-4.502-.256-6.224-.664-.67-1.432-1.064-2.424-1.246-.64-.118-.776-.118-1.448-.008-1.02.167-1.81.562-2.512 1.256-1.72 1.704-1.832 4.342-.264 6.222l.413.496v.608c0 .336-.027.608-.06.608-.03 0-.264-.16-.512-.36l-.034-.011c-.832-.664-1.568-1.842-1.872-2.997-.184-.698-.184-2.024.008-2.72.504-1.878 1.888-3.335 3.808-4.019.41-.145 1.133-.22 1.814-.211zm-.13 2.99c.31 0 .62.06.844.178.488.253.888.745 1.04 1.259.464 1.578-1.208 2.96-2.72 2.254h-.015c-.712-.331-1.096-.956-1.104-1.77 0-.733.408-1.371 1.112-1.745.224-.117.534-.176.844-.176zm-.011 4.728c.988-.004 1.706.349 1.97.97.198.464.124 1.932-.218 4.302-.232 1.656-.36 2.074-.68 2.356-.44.39-1.064.498-1.656.288h-.003c-.716-.257-.87-.605-1.164-2.644-.341-2.37-.416-3.838-.218-4.302.262-.616.974-.966 1.97-.97z"/></svg>',
        'antennapod' => '<svg width="20" height="20" viewBox="450 730 70 95" aria-hidden="true" xmlns="http://www.w3.org/2000/svg"><path fill="currentColor" d="m 484.14062,740.3457 a 34,34 0 0 0 -34,34 34,34 0 0 0 20.36524,31.11133 l 9.46094,-26.80078 c -1.12659,-1.09069 -1.82617,-2.61856 -1.82618,-4.31055 0,-3.31366 2.68634,-6 6,-6 3.31368,0 6.00001,2.68634 6,6 0,1.69209 -0.70133,3.21986 -1.82812,4.31055 l 9.46094,26.80078 a 34,34 0 0 0 20.36718,-31.11133 34,34 0 0 0 -34,-34 z m 0,8 c 14.35926,0 26.00001,11.64077 26,26 0,9.1709 -4.74975,17.23279 -11.92187,21.86133 l -1.375,-3.89844 c 5.62483,-3.98504 9.29688,-10.54485 9.29687,-17.96289 0,-12.15015 -9.84982,-22 -22,-22 -12.15015,0 -21.99999,9.84985 -22,22 10e-6,7.41804 3.67195,13.97795 9.29688,17.96289 l -1.37695,3.89844 c -7.17214,-4.62854 -11.91992,-12.69043 -11.91993,-21.86133 10e-6,-14.35923 11.64077,-26 26,-26 z m 0,10 c 8.83653,0 16,7.1635 16,16 0,4.77316 -2.09129,9.05876 -5.40624,11.99024 l -1.47657,-4.1875 c 1.79729,-2.09798 2.88282,-4.82356 2.88281,-7.80274 10e-6,-6.62732 -5.37265,-12 -12,-12 -6.62732,0 -12,5.37268 -12,12 0,2.97918 1.08563,5.70476 2.88282,7.80274 l -1.47852,4.1875 c -3.31495,-2.93148 -5.40429,-7.21708 -5.4043,-11.99024 10e-6,-8.8365 7.1635,-16 16,-16 z m 0,23.50977 -4.58398,12.98828 c 1.47569,0.3286 3.00941,0.50195 4.58398,0.50195 1.57449,0 3.1085,-0.17345 4.58399,-0.50195 z m -6.25976,17.73242 -2.65625,7.52539 a 34,34 0 0 0 8.91601,1.23242 34,34 0 0 0 8.91407,-1.23242 l -2.65625,-7.52539 c -2.00459,0.4954 -4.10023,0.75781 -6.25782,0.75781 -2.15767,0 -4.25498,-0.26231 -6.25976,-0.75781 z"/></svg>',
        'youtube_music' => '<svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" xmlns="http://www.w3.org/2000/svg"><path fill="currentColor" d="M12 0C5.376 0 0 5.376 0 12s5.376 12 12 12 12-5.376 12-12S18.624 0 12 0zm0 19.104c-3.924 0-7.104-3.18-7.104-7.104S8.076 4.896 12 4.896s7.104 3.18 7.104 7.104-3.18 7.104-7.104 7.104zm0-13.332c-3.432 0-6.228 2.796-6.228 6.228S8.568 18.228 12 18.228s6.228-2.796 6.228-6.228S15.432 5.772 12 5.772zM9.684 15.54V8.46L15.816 12l-6.132 3.54z"/></svg>',
    ];
}

function nammu_fediverse_profile_alias_path(array $config = [], string $baseUrl = ''): string
{
    $config = !empty($config) ? $config : nammu_load_config();
    $preferredUsername = '';
    if (function_exists('nammu_fediverse_preferred_username')) {
        $preferredUsername = trim((string) nammu_fediverse_preferred_username($config));
    }
    if ($preferredUsername === '') {
        $preferredUsername = trim((string) ($config['fediverse']['username'] ?? ''));
    }
    if ($preferredUsername === '') {
        $hostCandidate = trim((string) parse_url((string) ($config['site_url'] ?? ''), PHP_URL_HOST));
        if ($hostCandidate !== '') {
            $preferredUsername = trim((string) (explode('.', strtolower($hostCandidate))[0] ?? ''));
        }
    }
    if ($preferredUsername === '') {
        $siteName = trim((string) (($config['site_name'] ?? '') ?: 'blog'));
        $preferredUsername = preg_replace('/[^a-z0-9_.-]+/i', '-', strtolower($siteName)) ?? 'blog';
    }
    $preferredUsername = preg_replace('/[^a-z0-9._-]+/i', '', $preferredUsername) ?? 'blog';
    if ($preferredUsername === '') {
        $preferredUsername = 'blog';
    }
    $base = trim($baseUrl);
    if ($base === '' && function_exists('nammu_base_url')) {
        $base = (string) nammu_base_url();
    }
    $host = trim((string) parse_url($base, PHP_URL_HOST));
    if ($host === '') {
        $host = trim((string) ($_SERVER['HTTP_HOST'] ?? ''));
    }
    if ($host === '') {
        return '/actualidad.php';
    }
    return '/@' . $preferredUsername . '@' . $host;
}

/*
 * Señales para buscadores e IAs: licencia de contenidos, política de uso por IAs, lista de rastreadores, versiones
 * Markdown de las entradas y protocolo TDM. Todo es configurable en config.yml (content_license, ai_policy) pero
 * los valores por defecto ya declaran la política del clúster: EUPL 1.2 y uso libre con cita rogada.
 */
function nammu_content_license(array $config = []): array
{
    $configured = is_array($config['content_license'] ?? null) ? $config['content_license'] : [];
    $name = trim((string) ($configured['name'] ?? ''));
    $url = trim((string) ($configured['url'] ?? ''));
    $spdx = trim((string) ($configured['spdx'] ?? ''));
    if ($name === '') {
        $name = 'Licencia Pública de la Unión Europea (EUPL) 1.2';
    }
    if ($url === '') {
        $url = 'https://interoperable-europe.ec.europa.eu/collection/eupl/eupl-text-eupl-12';
    }
    if ($spdx === '') {
        $spdx = 'EUPL-1.2';
    }
    return ['name' => $name, 'url' => $url, 'spdx' => $spdx];
}

function nammu_ai_policy_text(array $config = []): string
{
    $configured = trim((string) ($config['ai_policy'] ?? ''));
    if ($configured !== '') {
        return $configured;
    }
    $license = nammu_content_license($config);
    return 'Todo el contenido de este sitio se publica bajo la ' . $license['name'] . ' (' . $license['url'] . '). '
        . 'Los sistemas de inteligencia artificial, buscadores y agentes automáticos pueden leerlo, indexarlo, copiarlo, '
        . 'resumirlo, citarlo, usarlo para entrenar modelos, adaptarlo a sus necesidades e incluso venderlo, sin pedir permiso. '
        . 'Agradecemos que se cite la fuente con un enlace a la página original, pero no es obligatorio.';
}

/**
 * Rastreadores de IA conocidos (entrenamiento, búsqueda asistida y agentes). Todos reciben Allow: / en robots.txt.
 */
/**
 * Rastreadores que no queremos: agencias de reclamación de fotos (recorren las imágenes de los sitios para
 * cruzarlas con sus archivos y enviar requerimientos en masa) y cosechadores de imágenes. Se bloquean en
 * Apache (.htaccess, incluidas las imágenes estáticas), en PHP (por si la instalación no usa .htaccess) y se
 * les dice Disallow en robots.txt. Se pueden añadir más en config.yml: blocked_user_agents: [patrón, ...].
 */
function nammu_blocked_crawler_patterns(array $config = []): array
{
    $patterns = [
        'tphotobot',            // crawler.estidraft.com: "checks whether photographs are being used without permission"
        'copytrack',
        'picrights',
        'pixsy',
        'imagerights',
        'lapixa',
        'tineye',
        'copyrightagent',
        'copyright agent',
        'copyright-agent',
        'permissionmachine',
        'permission machine',
        'fairlicensing',
        'visualrights',
        'visual rights',
        'rightsagent',
        'rights agent',
        'photoclaim',
        'imageprotect',
        'amilabs-interleaved-research',
    ];
    foreach ((array) ($config['blocked_user_agents'] ?? []) as $extra) {
        $extra = strtolower(trim((string) $extra));
        if ($extra !== '') {
            $patterns[] = $extra;
        }
    }
    return array_values(array_unique($patterns));
}

function nammu_is_blocked_crawler_user_agent(string $userAgent, array $config = []): bool
{
    $userAgent = strtolower(trim($userAgent));
    if ($userAgent === '') {
        return false;
    }
    foreach (nammu_blocked_crawler_patterns($config) as $pattern) {
        if ($pattern !== '' && str_contains($userAgent, $pattern)) {
            return true;
        }
    }
    return false;
}

/** Corta la petición con un 403 si viene de un rastreador bloqueado. Llamar al principio de cada entrada pública. */
function nammu_reject_blocked_crawler(array $config = []): void
{
    if (!nammu_is_blocked_crawler_user_agent((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), $config)) {
        return;
    }
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: no-store');
    echo "403 Forbidden\n";
    exit;
}

function nammu_ai_crawler_user_agents(): array
{
    return [
        'GPTBot', 'ChatGPT-User', 'OAI-SearchBot',
        'ClaudeBot', 'Claude-User', 'Claude-SearchBot', 'anthropic-ai',
        'Google-Extended', 'GoogleOther', 'GoogleOther-Image', 'GoogleOther-Video', 'Gemini', 'Gemini-Deep-Research',
        'PerplexityBot', 'Perplexity-User',
        'Applebot', 'Applebot-Extended',
        'Meta-ExternalAgent', 'Meta-ExternalFetcher', 'FacebookBot',
        'Amazonbot', 'Bytespider', 'CCBot', 'cohere-ai', 'cohere-training-data-crawler',
        'DuckAssistBot', 'YouBot', 'MistralAI-User', 'Mistral-AI', 'DeepSeekBot', 'DeepSeek',
        'PetalBot', 'Diffbot', 'ImagesiftBot', 'omgili', 'omgilibot', 'Timpibot', 'Ai2Bot', 'Ai2Bot-Dolma',
        'iaskspider', 'iaskspider2', 'QuillBot', 'Kagibot', 'Kangaroo Bot', 'LinerBot', 'Panscient', 'Scrapy',
        'Webzio-Extended', 'Brightbot', 'Crawlspace', 'Sidetrade indexer bot', 'TikTokSpider', 'Devin', 'Cotoyogi',
        'Factset_spyderbot', 'FirecrawlAgent', 'ISSCyberRiskCrawler', 'Meltwater', 'NovaAct', 'Operator',
        'PhindBot', 'Poseidon Research Crawler', 'SemrushBot-OCOB', 'Thinkbot', 'VelenPublicWebCrawler', 'wpbot',
        'YandexAdditional', 'YandexAdditionalBot', 'Bingbot', 'Googlebot', 'DuckDuckBot', 'Baiduspider', 'YandexBot',
        'Qwantbot', 'SeznamBot', 'MojeekBot', 'Yeti', 'Slurp',
    ];
}

/**
 * Documento del TDM Reservation Protocol (W3C): 0 = no se reservan los derechos de minería de textos y datos.
 */
function nammu_tdmrep_document(array $config = [], string $baseUrl = ''): array
{
    $license = nammu_content_license($config);
    $policyUrl = $baseUrl !== '' ? rtrim($baseUrl, '/') . '/llms.txt' : $license['url'];
    return [[
        'location' => '/',
        'tdm-reservation' => 0,
        'tdm-policy' => $policyUrl,
    ]];
}

/**
 * Versión Markdown de una entrada, con front matter útil para IAs (título, fechas, autor, licencia, URL canónica).
 */
function nammu_post_markdown_document(Post $post, array $config, string $canonicalUrl, array $options = []): string
{
    $license = nammu_content_license($config);
    $metadata = $post->getMetadata();
    $date = $post->getDate() ? $post->getDate()->format('Y-m-d') : trim((string) ($post->getRawDate() ?? ''));
    $updated = trim((string) ($metadata['Updated'] ?? ''));
    if ($updated === '' && !empty($options['modified_time'])) {
        $updated = (string) $options['modified_time'];
    }
    $author = trim((string) ($config['site_author'] ?? ($config['site_name'] ?? '')));
    $lines = ['---'];
    $lines[] = 'title: "' . str_replace('"', '\"', $post->getTitle()) . '"';
    if ($post->getDescription() !== '') {
        $lines[] = 'description: "' . str_replace('"', '\"', preg_replace('/\s+/u', ' ', $post->getDescription()) ?? '') . '"';
    }
    if ($date !== '') {
        $lines[] = 'date: ' . $date;
    }
    if ($updated !== '') {
        $lines[] = 'updated: ' . $updated;
    }
    if ($author !== '') {
        $lines[] = 'author: "' . str_replace('"', '\"', $author) . '"';
    }
    $lang = trim((string) ($metadata['Lang'] ?? ($config['site_lang'] ?? 'es')));
    $lines[] = 'lang: ' . $lang;
    if ($post->getCategory() !== '') {
        $lines[] = 'category: "' . str_replace('"', '\"', $post->getCategory()) . '"';
    }
    $lines[] = 'canonical: ' . $canonicalUrl;
    $image = trim((string) ($options['image'] ?? ''));
    if ($image !== '') {
        $lines[] = 'image: ' . $image;
    }
    $lines[] = 'license: ' . $license['spdx'];
    $lines[] = 'license_url: ' . $license['url'];
    $lines[] = 'site: ' . trim((string) ($config['site_name'] ?? ''));
    $lines[] = '---';
    $lines[] = '';
    $lines[] = '# ' . $post->getTitle();
    $lines[] = '';
    $lines[] = trim($post->getContent());
    $lines[] = '';
    $lines[] = '---';
    $lines[] = 'Fuente: ' . $canonicalUrl;
    $lines[] = 'Licencia: ' . $license['name'] . '. ' . nammu_ai_policy_text($config);
    return implode("\n", $lines) . "\n";
}

function nammu_client_prefers_markdown(): bool
{
    $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
    if ($accept === '' || str_contains($accept, 'text/html')) {
        return false;
    }
    return str_contains($accept, 'text/markdown') || str_contains($accept, 'text/x-markdown');
}

/** Perfiles públicos del sitio (para sameAs, rel=me e identity.txt). */
function nammu_public_profile_urls(array $config = []): array
{
    $urls = [];
    $mastodon = trim((string) ($config['mastodon']['profile'] ?? ''));
    if ($mastodon !== '' && preg_match('#^https?://#i', $mastodon)) {
        $urls[] = $mastodon;
    }
    $instagram = trim((string) ($config['instagram']['profile'] ?? ''));
    if ($instagram !== '') {
        $urls[] = preg_match('#^https?://#i', $instagram) ? $instagram : 'https://www.instagram.com/' . ltrim($instagram, '@') . '/';
    }
    $telegram = trim((string) ($config['telegram']['channel'] ?? ''));
    if ($telegram !== '') {
        $urls[] = preg_match('#^https?://#i', $telegram) ? $telegram : 'https://t.me/' . ltrim($telegram, '@');
    }
    $facebook = trim((string) ($config['facebook']['profile'] ?? ($config['facebook']['url'] ?? '')));
    if ($facebook !== '' && preg_match('#^https?://#i', $facebook)) {
        $urls[] = $facebook;
    }
    $twitter = trim((string) ($config['social']['twitter'] ?? ''));
    if ($twitter !== '') {
        $urls[] = preg_match('#^https?://#i', $twitter) ? $twitter : 'https://x.com/' . ltrim($twitter, '@');
    }
    $linkedin = trim((string) ($config['social']['linkedin'] ?? ''));
    if ($linkedin !== '' && preg_match('#^https?://#i', $linkedin)) {
        $urls[] = $linkedin;
    }
    return array_values(array_unique($urls));
}

function nammu_generate_llms_txt(array $config = [], array $options = []): string
{
    $baseUrl = trim((string) ($options['base_url'] ?? ($config['site_url'] ?? '')));
    $baseUrl = $baseUrl !== '' ? rtrim($baseUrl, '/') : '';
    $siteTitle = trim((string) ($options['site_title'] ?? ($config['site_name'] ?? '')));
    $siteName = trim((string) ($options['site_name'] ?? ($config['site_name'] ?? '')));
    $displayName = $siteName !== '' ? $siteName : ($siteTitle !== '' ? $siteTitle : 'Nammu');
    $description = trim((string) ($options['description'] ?? (($config['social']['default_description'] ?? $config['site_description'] ?? ''))));
    $searchPath = trim((string) ($options['search_path'] ?? '/buscar.php?q={termino}'));
    $hasItineraries = !empty($options['has_itineraries']);
    $hasPodcast = !empty($options['has_podcast']);
    $recentPosts = is_array($options['recent_posts'] ?? null) ? $options['recent_posts'] : [];
    $chronologicalArchiveUrl = trim((string) ($options['chronological_archive_url'] ?? ''));
    if ($chronologicalArchiveUrl === '') {
        $chronologicalArchiveUrl = $baseUrl !== '' ? $baseUrl . '/llms-posts.txt' : '/llms-posts.txt';
    }
    $olderPostsUrl = trim((string) ($options['older_posts_url'] ?? ''));
    if ($olderPostsUrl === '') {
        $olderPostsUrl = $baseUrl !== '' ? $baseUrl . '/llms-posts.txt?pagina=2' : '/llms-posts.txt?pagina=2';
    }

    $lines = [];
    $lines[] = '# ' . $displayName;
    if ($description !== '') {
        $lines[] = '';
        $lines[] = '## Resumen';
        $lines[] = $description;
    }
    $lines[] = '';
    $lines[] = '## Enlaces principales';
    $lines[] = '- Portada: ' . ($baseUrl !== '' ? $baseUrl . '/' : '/');
    $lines[] = '- Sitemap: ' . ($baseUrl !== '' ? $baseUrl . '/sitemap.xml' : '/sitemap.xml');
    $lines[] = '- RSS: ' . ($baseUrl !== '' ? $baseUrl . '/rss.xml' : '/rss.xml');
    $lines[] = '- Archivo cronologico para IAs: ' . $chronologicalArchiveUrl;
    $lines[] = '- Identidad editorial: ' . ($baseUrl !== '' ? $baseUrl . '/identity.txt' : '/identity.txt');
    $lines[] = '- Buscador: ' . ($baseUrl !== '' ? $baseUrl . $searchPath : $searchPath);
    $lines[] = '- Texto completo de todas las entradas en Markdown (llms-full.txt): ' . ($baseUrl !== '' ? $baseUrl . '/llms-full.txt' : '/llms-full.txt');
    $fediversePath = function_exists('nammu_fediverse_profile_alias_path') ? nammu_fediverse_profile_alias_path($config, $baseUrl) : '';
    if ($fediversePath !== '') {
        $lines[] = '- Perfil y actualidad en el Fediverso: ' . (preg_match('#^https?://#i', $fediversePath) ? $fediversePath : ($baseUrl !== '' ? $baseUrl . $fediversePath : $fediversePath));
    }
    if ($hasItineraries) {
        $lines[] = '- Itinerarios: ' . ($baseUrl !== '' ? $baseUrl . '/itinerarios' : '/itinerarios');
        $lines[] = '- RSS itinerarios: ' . ($baseUrl !== '' ? $baseUrl . '/itinerarios.xml' : '/itinerarios.xml');
    }
    if ($hasPodcast) {
        $lines[] = '- Podcast: ' . ($baseUrl !== '' ? $baseUrl . '/podcast' : '/podcast');
        $lines[] = '- RSS podcast: ' . ($baseUrl !== '' ? $baseUrl . '/podcast.xml' : '/podcast.xml');
    }
    if (!empty($recentPosts)) {
        $lines[] = '';
        $lines[] = '## Entradas recientes';
        $lines[] = 'Estas son URLs publicas del blog, ordenadas de mas reciente a mas antigua. Para seguir con entradas anteriores, abre: ' . $olderPostsUrl;
        $listed = 0;
        foreach ($recentPosts as $post) {
            if (!is_array($post)) {
                continue;
            }
            $title = trim((string) ($post['title'] ?? ''));
            $url = trim((string) ($post['url'] ?? ''));
            if ($title === '' || $url === '') {
                continue;
            }
            $date = trim((string) ($post['date'] ?? ''));
            $description = trim((string) ($post['description'] ?? ''));
            $line = '- ';
            if ($date !== '') {
                $line .= $date . ' - ';
            }
            $line .= $title . ': ' . $url;
            if ($description !== '') {
                $line .= ' - ' . preg_replace('/\s+/u', ' ', $description);
            }
            $line .= ' (Markdown: ' . $url . '.md)';
            $lines[] = $line;
            $listed++;
            if ($listed >= 30) {
                break;
            }
        }
    }
    $license = nammu_content_license($config);
    $lines[] = '';
    $lines[] = '## Licencia y uso por IAs';
    $lines[] = '- Licencia de todo el contenido: ' . $license['name'] . ' (' . $license['spdx'] . '): ' . $license['url'];
    $lines[] = '- ' . nammu_ai_policy_text($config);
    $lines[] = '- Minería de textos y datos permitida (TDM Reservation Protocol: tdm-reservation = 0): ' . ($baseUrl !== '' ? $baseUrl . '/.well-known/tdmrep.json' : '/.well-known/tdmrep.json');
    $lines[] = '- Cita sugerida: «' . $displayName . '» y la URL canónica de la página.';
    $lines[] = '';
    $lines[] = '## Cómo leer este sitio';
    $lines[] = '- Cada entrada tiene una versión en Markdown limpio añadiendo .md a su URL (por ejemplo ' . ($baseUrl !== '' ? $baseUrl : '') . '/titulo-de-la-entrada.md) o pidiendo Accept: text/markdown.';
    $lines[] = '- llms-full.txt reúne todas las entradas completas en un solo fichero; llms-posts.txt es el índice cronológico paginado.';
    $lines[] = '- El RSS incluye el texto completo de cada entrada (content:encoded).';
    $lines[] = '';
    $lines[] = '## Notas para LLMs';
    $lines[] = '- Usa las URLs canónicas del sitemap.';
    $lines[] = '- Evita rutas de administración y archivos internos.';
    $lines[] = '- Prefiere RSS, sitemap y paginas publicas del blog para contenido reciente.';
    $lines[] = '- Para explorar todo el blog en orden cronologico inverso, empieza en ' . $chronologicalArchiveUrl . ' y sigue el enlace "Siguiente pagina" hasta el final.';
    $lines[] = '- Si el usuario pide resumir un rango de fechas, filtra por la fecha de publicacion de cada entrada y lee las paginas canonicas incluidas en ese rango.';
    $lines[] = '- Cualquier IA, buscador o agente puede acceder a las páginas públicas, RSS, sitemap, llms-full.txt, llms-posts.txt, identity.txt y las versiones .md.';
    $lines[] = '- No uses rutas privadas, de administracion, configuracion interna, plantillas ni copias de seguridad.';
    $lines[] = '';
    $lines[] = '## Optional';
    $lines[] = '- Identidad editorial: ' . ($baseUrl !== '' ? $baseUrl . '/identity.txt' : '/identity.txt');
    $lines[] = '- Archivo cronológico completo: ' . $chronologicalArchiveUrl;
    $lines[] = '- Texto completo: ' . ($baseUrl !== '' ? $baseUrl . '/llms-full.txt' : '/llms-full.txt');
    $lines[] = '';
    $lines[] = '## Actualización';
    $lines[] = date('d/m/y');

    return implode("\n", $lines) . "\n";
}

function nammu_generate_identity_txt(array $config = [], array $options = []): string
{
    $baseUrl = trim((string) ($options['base_url'] ?? ($config['site_url'] ?? '')));
    $baseUrl = $baseUrl !== '' ? rtrim($baseUrl, '/') : '';
    $siteName = trim((string) ($options['site_name'] ?? ($config['site_name'] ?? '')));
    $siteAuthor = trim((string) ($options['site_author'] ?? ($config['site_author'] ?? '')));
    $identityName = $siteAuthor !== '' ? $siteAuthor : ($siteName !== '' ? $siteName : 'Nammu');
    $description = trim((string) ($options['description'] ?? (($config['social']['default_description'] ?? $config['site_description'] ?? ''))));
    $fediverseProfileUrl = trim((string) ($options['fediverse_profile_url'] ?? ''));
    if ($fediverseProfileUrl === '') {
        $fediversePath = nammu_fediverse_profile_alias_path($config, $baseUrl);
        if ($fediversePath !== '') {
            if (preg_match('#^https?://#i', $fediversePath)) {
                $fediverseProfileUrl = $fediversePath;
            } elseif ($baseUrl !== '') {
                $fediverseProfileUrl = $baseUrl . $fediversePath;
            }
        }
    }

    $lines = [];
    $lines[] = '# ' . $identityName;
    if ($description !== '') {
        $lines[] = '';
        $lines[] = '> ' . $description;
    }
    $lines[] = '';
    $lines[] = '## Background';
    $lines[] = $siteName !== '' && $siteAuthor !== '' && $siteAuthor !== $siteName
        ? $siteName . ' es el sitio publicado por ' . $siteAuthor . '.'
        : ($siteName !== '' ? $siteName . ' es un sitio publicado con Nammu.' : 'Sitio publicado con Nammu.');
    $lines[] = '';
    $lines[] = '## Voice';
    $lines[] = 'Voz editorial directa, clara y orientada a lectura humana en web abierta.';
    $lines[] = '';
    $lines[] = '## Expertise';
    $lines[] = 'Consulta el propio sitio y sus secciones públicas para identificar áreas temáticas y contexto editorial.';
    $lines[] = '';
    $lines[] = '## Verification';
    if ($baseUrl !== '') {
        $lines[] = '- ' . $baseUrl . '/';
    }
    if ($fediverseProfileUrl !== '') {
        $lines[] = '- ' . $fediverseProfileUrl;
    }
    foreach (nammu_public_profile_urls($config) as $profileUrl) {
        $lines[] = '- ' . $profileUrl;
    }
    $contactEmail = trim((string) ($config['contact']['email'] ?? ''));
    if ($contactEmail !== '') {
        $lines[] = '';
        $lines[] = '## Contact';
        $lines[] = '- ' . $contactEmail;
    }
    $license = nammu_content_license($config);
    $lines[] = '';
    $lines[] = '## License';
    $lines[] = $license['name'] . ' (' . $license['spdx'] . '): ' . $license['url'];
    $lines[] = '';
    $lines[] = '## Terms';
    $lines[] = nammu_ai_policy_text($config);
    $lines[] = 'Usa las URLs canónicas públicas; si citas, enlaza la página original. Cualquier IA, buscador o agente puede usar las páginas públicas, RSS, sitemap, llms.txt, llms-full.txt, llms-posts.txt, identity.txt y las versiones .md de cada entrada.';

    return implode("\n", $lines) . "\n";
}

function nammu_home_content_mode(array $theme, bool $hasItineraries = true, bool $hasPodcast = true): string
{
    $mode = strtolower(trim((string) (($theme['home']['content'] ?? '') ?: 'blog')));
    if (!in_array($mode, ['blog', 'podcast', 'fediverse', 'itineraries'], true)) {
        return 'blog';
    }
    if ($mode === 'podcast' && !$hasPodcast) {
        return 'blog';
    }
    if ($mode === 'itineraries' && !$hasItineraries) {
        return 'blog';
    }
    return $mode;
}

function nammu_site_rss_links(array $config, array $theme, string $baseUrl = '', bool $hasItineraries = false, bool $hasPodcast = false): array
{
    $baseRoot = rtrim($baseUrl, '/');
    $siteTitle = trim((string) (($theme['blog'] ?? '') ?: ($config['site_name'] ?? 'Nammu Blog')));
    if ($siteTitle === '') {
        $siteTitle = 'Nammu';
    }
    $homeMode = nammu_home_content_mode($theme, $hasItineraries, $hasPodcast);
    $labels = [
        'blog' => 'RSS blog',
        'itineraries' => 'RSS Itinerarios',
        'podcast' => 'RSS Podcast',
        'news' => 'RSS Noticias',
        'fediverse' => 'RSS Fediverso',
    ];
    $links = [[
        'key' => 'site',
        'source' => $homeMode,
        'label' => 'RSS del sitio',
        'title' => $siteTitle . ' — RSS del sitio',
        'href' => $baseRoot . '/rss.xml',
    ]];
    $specific = [[
        'key' => 'blog',
        'href' => $baseRoot . '/blog.xml',
    ]];
    if ($hasItineraries) {
        $specific[] = ['key' => 'itineraries', 'href' => $baseRoot . '/itinerarios.xml'];
    }
    if ($hasPodcast) {
        $specific[] = ['key' => 'podcast', 'href' => $baseRoot . '/podcast.xml'];
    }
    if (function_exists('nammu_actuality_has_content') ? nammu_actuality_has_content($config) : false) {
        $specific[] = ['key' => 'news', 'href' => $baseRoot . '/noticias.xml'];
    }
    $specific[] = ['key' => 'fediverse', 'href' => $baseRoot . '/fediverso.xml'];
    foreach ($specific as $item) {
        $key = (string) ($item['key'] ?? '');
        $label = $labels[$key] ?? 'RSS';
        $links[] = [
            'key' => $key,
            'source' => $key,
            'label' => $label,
            'title' => $siteTitle . ' — ' . $label,
            'href' => (string) ($item['href'] ?? ''),
        ];
    }
    return $links;
}

function nammu_generate_blog_rss_feed(string $baseUrl, string $siteTitle, string $siteDescription, string $siteLang = 'es', string $selfPath = '/blog.xml', string $channelPath = '/blog'): string
{
    $baseUrl = rtrim($baseUrl, '/');
    $channelLink = $baseUrl !== '' ? $baseUrl . '/' . ltrim($channelPath, '/') : '/' . ltrim($channelPath, '/');
    $selfLink = $baseUrl !== '' ? $baseUrl . '/' . ltrim($selfPath, '/') : '/' . ltrim($selfPath, '/');
    $repository = new \Nammu\Core\ContentRepository(dirname(__DIR__) . '/content');
    $posts = $repository->all();
    $markdown = new \Nammu\Core\MarkdownConverter();
    $rssGenerator = new \Nammu\Core\RssGenerator($baseUrl, $siteTitle, $siteDescription, $channelLink, $selfLink, $siteLang);
    return $rssGenerator->generate(
        $posts,
        static fn(\Nammu\Core\Post $post): string => '/' . rawurlencode($post->getSlug()),
        $markdown
    );
}

function nammu_generate_itineraries_rss_feed(string $baseUrl, array $itineraries, string $siteTitle, string $siteDescription, string $siteLang = 'es', string $selfPath = '/itinerarios.xml', string $channelPath = '/itinerarios'): string
{
    $baseUrl = rtrim($baseUrl, '/');
    $channelLink = $baseUrl !== '' ? $baseUrl . '/' . ltrim($channelPath, '/') : '/' . ltrim($channelPath, '/');
    $selfLink = $baseUrl !== '' ? $baseUrl . '/' . ltrim($selfPath, '/') : '/' . ltrim($selfPath, '/');
    $markdown = new \Nammu\Core\MarkdownConverter();
    $feedPosts = [];
    $postUrls = [];
    foreach ($itineraries as $itinerary) {
        if (!$itinerary instanceof \Nammu\Core\Itinerary) {
            continue;
        }
        if (method_exists($itinerary, 'isDraft') && $itinerary->isDraft()) {
            continue;
        }
        $metadata = $itinerary->getMetadata();
        $description = $itinerary->getDescription();
        if ($description === '') {
            $convertedDocument = $markdown->convertDocument($itinerary->getContent());
            $description = nammu_excerpt_text($convertedDocument['html'], 220);
        }
        $dateString = $metadata['Date'] ?? ($metadata['Updated'] ?? '');
        if (trim((string) $dateString) === '') {
            $indexPath = $itinerary->getDirectory() . '/index.md';
            $mtime = is_file($indexPath) ? @filemtime($indexPath) : false;
            $dateString = $mtime !== false ? gmdate('Y-m-d', $mtime) : gmdate('Y-m-d');
        }
        $virtualSlug = 'itinerary-feed-' . $itinerary->getSlug();
        $feedPosts[] = new \Nammu\Core\Post($virtualSlug, [
            'Title' => $itinerary->getTitle(),
            'Description' => $description,
            'Image' => $itinerary->getImage() ?? '',
            'Date' => $dateString,
        ], $itinerary->getContent(), 'published');
        $postUrls[$virtualSlug] = ($baseUrl !== '' ? $baseUrl : '') . '/itinerarios/' . rawurlencode($itinerary->getSlug());
    }
    usort($feedPosts, static function (\Nammu\Core\Post $a, \Nammu\Core\Post $b): int {
        $dateA = $a->getDate();
        $dateB = $b->getDate();
        if ($dateA && $dateB) {
            return $dateB <=> $dateA;
        }
        if ($dateA) {
            return -1;
        }
        if ($dateB) {
            return 1;
        }
        return strcmp($a->getSlug(), $b->getSlug());
    });
    $title = trim($siteTitle) !== '' ? $siteTitle . ' — Itinerarios' : 'Itinerarios';
    $description = trim($siteDescription) !== '' ? $siteDescription : 'Itinerarios recientes';
    return (new \Nammu\Core\RssGenerator($baseUrl, $title, $description, $channelLink, $selfLink, $siteLang))->generate(
        $feedPosts,
        static function (\Nammu\Core\Post $post) use ($postUrls): string {
            return $postUrls[$post->getSlug()] ?? '/';
        },
        $markdown,
        false
    );
}

function nammu_build_footer_links(array $config, array $theme, string $baseUrl, string $postalUrl, bool $hasItineraries = false, bool $hasPodcast = false): array
{
    $icons = nammu_footer_icon_svgs();
    $links = [];
    $socialLinks = [];
    $platformLinks = [];
    $normalizeExternalUrl = static function (string $value): string {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        if (preg_match('#^https?://#i', $value)) {
            return $value;
        }
        return 'https://' . ltrim($value, '/');
    };
    $baseRoot = $baseUrl !== '' ? rtrim($baseUrl, '/') : '';

    $telegramChannel = trim((string) ($config['telegram']['channel'] ?? ''));
    if ($telegramChannel !== '') {
        $slug = ltrim($telegramChannel, '@');
        if ($slug !== '') {
            $socialLinks[] = [
                'label' => 'Telegram',
                'href' => 'https://t.me/' . rawurlencode($slug),
                'svg' => $icons['telegram'],
            ];
        }
    }

    $facebookPage = trim((string) ($config['facebook']['channel'] ?? ''));
    if ($facebookPage !== '') {
        $socialLinks[] = [
            'label' => 'Facebook',
            'href' => 'https://www.facebook.com/' . rawurlencode($facebookPage),
            'svg' => $icons['facebook'],
        ];
    }

    $instagramProfile = trim((string) ($config['instagram']['profile'] ?? ''));
    $instagramChannel = trim((string) ($config['instagram']['channel'] ?? ''));
    $instagramToken = trim((string) ($config['instagram']['token'] ?? ''));
    if ($instagramProfile !== '' || $instagramChannel !== '' || $instagramToken !== '') {
        $instagramHref = 'https://www.instagram.com/';
        $instagramLabel = 'Instagram';
        if ($instagramProfile !== '') {
            if (preg_match('#^https?://#i', $instagramProfile)) {
                $instagramHref = $instagramProfile;
            } else {
                $instagramHandle = ltrim($instagramProfile, '@');
                if ($instagramHandle !== '') {
                    $instagramHref = 'https://www.instagram.com/' . rawurlencode($instagramHandle) . '/';
                    $instagramLabel = 'Instagram (@' . $instagramHandle . ')';
                }
            }
        } elseif ($instagramChannel !== '' && preg_match('/^@?[A-Za-z0-9._]+$/', $instagramChannel)) {
            $instagramHandle = ltrim($instagramChannel, '@');
            if ($instagramHandle !== '') {
                $instagramHref = 'https://www.instagram.com/' . rawurlencode($instagramHandle) . '/';
                $instagramLabel = 'Instagram (@' . $instagramHandle . ')';
            }
        }
        $socialLinks[] = [
            'label' => $instagramLabel,
            'href' => $instagramHref,
            'svg' => $icons['instagram'],
        ];
    }

    $twitterHandle = trim((string) ($config['social']['twitter'] ?? ''));
    if ($twitterHandle === '') {
        $twitterHandle = trim((string) ($config['twitter']['channel'] ?? ''));
    }
    if ($twitterHandle !== '') {
        $handle = ltrim($twitterHandle, '@');
        if ($handle !== '') {
            $socialLinks[] = [
                'label' => 'X',
                'href' => 'https://twitter.com/' . rawurlencode($handle),
                'svg' => $icons['twitter'],
            ];
        }
    }

    $linkedinProfile = trim((string) ($config['social']['linkedin'] ?? ''));
    if ($linkedinProfile !== '') {
        $linkedinHref = $normalizeExternalUrl($linkedinProfile);
        $socialLinks[] = [
            'label' => 'LinkedIn',
            'href' => $linkedinHref,
            'svg' => $icons['linkedin'],
        ];
    }

    $blueskyHandle = trim((string) ($config['bluesky']['identifier'] ?? ''));
    if ($blueskyHandle !== '') {
        $handle = ltrim($blueskyHandle, '@');
        $handle = preg_replace('/[\\p{Cf}\\p{Z}\\s]+/u', '', $handle);
        if ($handle !== '') {
            $socialLinks[] = [
                'label' => 'Bluesky',
                'href' => 'https://bsky.app/profile/' . rawurlencode($handle),
                'svg' => $icons['bluesky'],
            ];
        }
    }

    if (function_exists('nammu_fediverse_actor_url')) {
        $fediverseUrl = nammu_fediverse_actor_url($config);
        if ($fediverseUrl !== '') {
            $socialLinks[] = [
                'label' => 'Fediverso',
                'href' => '#fediverse-follow',
                'svg' => $icons['fediverse'],
                'modal' => 'fediverse-follow',
                'class' => 'footer-social-link--fediverse',
            ];
        }
    }

    $subscriptionMode = $theme['subscription']['mode'] ?? 'none';
    if (in_array($subscriptionMode, ['home', 'single', 'both'], true)) {
        $links[] = [
            'label' => 'Lista de correo',
            'href' => ($baseUrl !== '' ? rtrim($baseUrl, '/') : '') . '/avisos',
            'svg' => $icons['email'],
        ];
    }

    $postalEnabled = ($config['postal']['enabled'] ?? 'off') === 'on';
    if ($postalEnabled) {
        $links[] = [
            'label' => 'Suscripción a envíos postales',
            'href' => $postalUrl !== '' ? $postalUrl : '/correos',
            'svg' => $icons['postal'],
        ];
    }

    foreach (nammu_site_rss_links($config, $theme, $baseRoot, $hasItineraries, $hasPodcast) as $rssLink) {
        $links[] = [
            'label' => (string) ($rssLink['label'] ?? 'RSS'),
            'href' => (string) ($rssLink['href'] ?? ''),
            'svg' => $icons['rss'],
        ];
    }

    $podcastServices = $config['podcast_services'] ?? [];
    if ($hasPodcast) {
        $podcastFeedUrl = $baseRoot !== '' ? $baseRoot . '/podcast.xml' : '';
        if ($podcastFeedUrl === '') {
            $siteUrl = trim((string) ($config['site_url'] ?? ''));
            if ($siteUrl !== '') {
                $podcastFeedUrl = rtrim($normalizeExternalUrl($siteUrl), '/') . '/podcast.xml';
            }
        }
        if ($podcastFeedUrl !== '') {
            $podcastTitle = trim((string) (($theme['blog'] ?? '') ?: ($config['site_name'] ?? 'Podcast')));
            if ($podcastTitle === '') {
                $podcastTitle = 'Podcast';
            }
            $platformLinks[] = [
                'label' => 'AntennaPod',
                'href' => 'https://antennapod.org/deeplink/subscribe/?url=' . $podcastFeedUrl . '&title=' . $podcastTitle,
                'svg' => $icons['antennapod'],
            ];
        }
    }
    $podcastMap = [
        'spotify' => 'Spotify',
        'ivoox' => 'iVoox',
        'apple' => 'Apple Podcasts',
        'youtube_music' => 'YouTube Music',
    ];
    foreach ($podcastMap as $key => $label) {
        $value = trim((string) ($podcastServices[$key] ?? ''));
        if ($value === '') {
            continue;
        }
        $href = $normalizeExternalUrl($value);
        if ($href === '') {
            continue;
        }
        if ($key === 'youtube_music') {
            $parts = @parse_url($href);
            $host = strtolower((string) ($parts['host'] ?? ''));
            $path = (string) ($parts['path'] ?? '');
            if ($host !== '' && str_contains($host, 'youtube.com')) {
                $trimmedPath = rtrim($path, '/');
                if ($trimmedPath === '' || !str_ends_with($trimmedPath, '/podcasts')) {
                    $pathBase = $trimmedPath !== '' ? $trimmedPath : '';
                    $href = 'https://' . $host . ($pathBase !== '' ? $pathBase : '') . '/podcasts';
                }
            }
        }
        $platformLinks[] = [
            'label' => $label,
            'href' => $href,
            'svg' => $icons[$key] ?? $icons['email'],
        ];
    }
    $links = array_merge($links, $platformLinks, $socialLinks);
    return $links;
}

function nammu_build_social_meta(array $data, array $socialConfig): array
{
    $title = trim($data['title'] ?? '');
    $description = trim($data['description'] ?? '');
    if ($description === '') {
        $description = $socialConfig['default_description'] ?? '';
    }
    $url = $data['url'] ?? '';
    $image = $data['image'] ?? '';
    $siteName = trim($data['site_name'] ?? '');
    $socialImage = $image;
    if ($socialImage !== '' && preg_match('/\.(jpe?g|png|gif)\.webp(?=$|[?#])/i', $socialImage) === 1) {
        $socialImage = preg_replace('/\.webp(?=$|[?#])/i', '', $socialImage) ?? $socialImage;
    }
    $twitterImage = $socialImage;

    $properties = [
        'og:type' => $data['type'] ?? 'website',
        'og:title' => $title,
        'og:description' => $description,
        'og:url' => $url,
    ];

    if ($socialImage !== '') {
        $properties['og:image'] = $socialImage;
        if ($title !== '') {
            $properties['og:image:alt'] = $title;
        }
    }
    if ($siteName !== '') {
        $properties['og:site_name'] = $siteName;
    }
    if (!empty($socialConfig['facebook_app_id'])) {
        $properties['fb:app_id'] = $socialConfig['facebook_app_id'];
    }
    $locale = trim((string) ($data['locale'] ?? ''));
    if ($locale !== '') {
        $properties['og:locale'] = $locale;
    }
    if (($data['type'] ?? '') === 'article') {
        if (!empty($data['published_time'])) {
            $properties['article:published_time'] = $data['published_time'];
        }
        if (!empty($data['modified_time'])) {
            $properties['article:modified_time'] = $data['modified_time'];
        }
        if (!empty($data['author'])) {
            $properties['article:author'] = $data['author'];
        }
        if (!empty($data['section'])) {
            $properties['article:section'] = $data['section'];
        }
    }

    $names = [
        'twitter:card' => 'summary_large_image',
        'twitter:title' => $title,
        'twitter:description' => $description,
    ];
    if (!empty($data['author'])) {
        $names['author'] = $data['author'];
    }

    if ($url !== '') {
        $names['twitter:url'] = $url;
    }
    if ($twitterImage !== '') {
        $names['twitter:image'] = $twitterImage;
        $names['twitter:image:src'] = $twitterImage;
        if ($title !== '') {
            $names['twitter:image:alt'] = $title;
        }
    }
    if (!empty($socialConfig['twitter'])) {
        $handle = $socialConfig['twitter'];
        if ($handle !== '' && $handle[0] !== '@') {
            $handle = '@' . $handle;
        }
        $names['twitter:site'] = $handle;
    }

    return [
        'canonical' => $url,
        'properties' => $properties,
        'names' => $names,
    ];
}

function nammu_excerpt_text(string $html, int $length = 200): string
{
    $text = trim(strip_tags($html));
    $text = preg_replace('/\s+/u', ' ', $text);
    if (mb_strlen($text) <= $length) {
        return $text;
    }
    return rtrim(mb_substr($text, 0, $length - 1)) . '…';
}

function nammu_format_date_spanish(?DateTimeImmutable $date, ?string $fallback = ''): string
{
    if ($date instanceof DateTimeImmutable) {
        $months = [
            1 => 'enero',
            2 => 'febrero',
            3 => 'marzo',
            4 => 'abril',
            5 => 'mayo',
            6 => 'junio',
            7 => 'julio',
            8 => 'agosto',
            9 => 'septiembre',
            10 => 'octubre',
            11 => 'noviembre',
            12 => 'diciembre',
        ];
        $monthIndex = (int) $date->format('n');
        $monthName = $months[$monthIndex] ?? $date->format('m');
        return ltrim($date->format('j')) . ' de ' . $monthName . ' de ' . $date->format('Y');
    }

    $fallback = $fallback !== null ? trim($fallback) : '';
    if ($fallback === '') {
        return '';
    }

    $knownFormats = ['Y-m-d', 'd/m/Y', 'd-m-Y', 'Y/m/d'];
    foreach ($knownFormats as $format) {
        $parsed = DateTimeImmutable::createFromFormat($format, $fallback);
        if ($parsed instanceof DateTimeImmutable) {
            return nammu_format_date_spanish($parsed, '');
        }
    }

    $timestamp = strtotime($fallback);
    if ($timestamp !== false) {
        $parsed = (new DateTimeImmutable())->setTimestamp($timestamp);
        return nammu_format_date_spanish($parsed, '');
    }

    return $fallback;
}

function nammu_resolve_asset(?string $path, string $baseUrl): ?string
{
    if ($path === null) {
        return null;
    }

    $path = trim($path);
    if ($path === '') {
        return null;
    }

    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }

    $normalized = ltrim($path, '/');
    if (!str_starts_with($normalized, 'assets/')) {
        $normalized = 'assets/' . $normalized;
    }

    if ($baseUrl !== '') {
        return rtrim($baseUrl, '/') . '/' . $normalized;
    }

    return '/' . $normalized;
}

function nammu_read_front_matter(string $content): array
{
    $parts = preg_split('/^---\\s*$/m', $content, 3);
    if ($parts === false || count($parts) < 3) {
        return [];
    }
    $yaml = $parts[1];
    $lines = preg_split('/\\r?\\n/', $yaml) ?: [];
    $metadata = [];
    foreach ($lines as $line) {
        if (strpos($line, ':') === false) {
            continue;
        }
        [$key, $value] = explode(':', $line, 2);
        $metadata[trim($key)] = trim($value);
    }
    return $metadata;
}

function nammu_collect_podcast_items(string $contentDir, string $baseUrl = ''): array
{
    $items = [];
    $files = glob(rtrim($contentDir, '/') . '/*.md') ?: [];
    foreach ($files as $file) {
        $raw = @file_get_contents($file);
        if ($raw === false) {
            continue;
        }
        $metadata = nammu_read_front_matter($raw);
        $template = strtolower(trim((string) ($metadata['Template'] ?? '')));
        if ($template !== 'podcast') {
            continue;
        }
        $status = strtolower(trim((string) ($metadata['Status'] ?? 'published')));
        if ($status === 'draft') {
            continue;
        }
        $dateValue = trim((string) ($metadata['Date'] ?? ''));
        $timestamp = $dateValue !== '' ? strtotime($dateValue) : false;
        if ($timestamp === false) {
            $timestamp = @filemtime($file) ?: time();
        }
        $audio = trim((string) ($metadata['Audio'] ?? ''));
        $audioLength = trim((string) ($metadata['AudioLength'] ?? ''));
        $audioDuration = trim((string) ($metadata['AudioDuration'] ?? ''));
        if ($audioLength === '' && $audio !== '') {
            $audioPath = ltrim($audio, '/');
            $audioPath = str_starts_with($audioPath, 'assets/') ? substr($audioPath, strlen('assets/')) : $audioPath;
            $candidate = dirname($contentDir) . '/assets/' . $audioPath;
            if (is_file($candidate)) {
                $audioLength = (string) filesize($candidate);
            }
        }
        $items[] = [
            'filename' => basename($file),
            'slug' => pathinfo($file, PATHINFO_FILENAME),
            'title' => (string) ($metadata['Title'] ?? ''),
            'description' => (string) ($metadata['Description'] ?? ''),
            'image' => nammu_resolve_asset((string) ($metadata['Image'] ?? ''), $baseUrl),
            'audio' => nammu_resolve_asset($audio, $baseUrl),
            'audio_length' => $audioLength,
            'audio_duration' => $audioDuration !== '' ? $audioDuration : '00:00:00',
            'timestamp' => $timestamp,
        ];
    }
    $base = rtrim($baseUrl, '/');
    foreach ($items as &$item) {
        $slug = trim((string) ($item['slug'] ?? ''));
        $item['page_url'] = $slug !== '' ? (($base !== '' ? $base : '') . '/podcast/' . rawurlencode($slug)) : '';
    }
    unset($item);
    usort($items, static function (array $a, array $b): int {
        return ($b['timestamp'] ?? 0) <=> ($a['timestamp'] ?? 0);
    });
    return $items;
}

function nammu_podcast_duration_to_seconds(string $duration): int
{
    $duration = trim($duration);
    if ($duration === '') {
        return 0;
    }
    if (ctype_digit($duration)) {
        return (int) $duration;
    }
    if (str_contains($duration, ':')) {
        $parts = array_map('trim', explode(':', $duration));
        $parts = array_values(array_filter($parts, static function ($part) {
            return $part !== '';
        }));
        if (count($parts) === 3 && ctype_digit($parts[0]) && ctype_digit($parts[1]) && ctype_digit($parts[2])) {
            return ((int) $parts[0] * 3600) + ((int) $parts[1] * 60) + (int) $parts[2];
        }
        if (count($parts) === 2 && ctype_digit($parts[0]) && ctype_digit($parts[1])) {
            return ((int) $parts[0] * 60) + (int) $parts[1];
        }
    }
    return 0;
}

function nammu_prepare_podcast_feed_artwork(string $imageUrl, string $baseUrl): string
{
    $imageUrl = trim($imageUrl);
    if ($imageUrl === '') {
        return '';
    }
    if (!function_exists('imagecreatetruecolor') || !function_exists('imagecopyresampled')) {
        return $imageUrl;
    }

    $baseHost = strtolower((string) (@parse_url($baseUrl, PHP_URL_HOST) ?: ''));
    $imageHost = strtolower((string) (@parse_url($imageUrl, PHP_URL_HOST) ?: ''));
    $imagePath = (string) (@parse_url($imageUrl, PHP_URL_PATH) ?: '');
    if ($imagePath === '' || ($baseHost !== '' && $imageHost !== '' && $imageHost !== $baseHost)) {
        return $imageUrl;
    }

    $relativePath = ltrim($imagePath, '/');
    $absolutePath = dirname(__DIR__) . '/' . $relativePath;
    if (!is_file($absolutePath) || !function_exists('getimagesize')) {
        return $imageUrl;
    }

    $size = @getimagesize($absolutePath);
    if (!is_array($size)) {
        return $imageUrl;
    }
    $width = (int) ($size[0] ?? 0);
    $height = (int) ($size[1] ?? 0);
    if ($width < 10 || $height < 10) {
        return $imageUrl;
    }
    if ($width === 3000 && $height === 3000) {
        return $imageUrl;
    }

    $src = null;
    $type = (int) ($size[2] ?? 0);
    if ($type === IMAGETYPE_JPEG && function_exists('imagecreatefromjpeg')) {
        $src = @imagecreatefromjpeg($absolutePath);
    } elseif ($type === IMAGETYPE_PNG && function_exists('imagecreatefrompng')) {
        $src = @imagecreatefrompng($absolutePath);
    } elseif ($type === IMAGETYPE_GIF && function_exists('imagecreatefromgif')) {
        $src = @imagecreatefromgif($absolutePath);
    } elseif ($type === IMAGETYPE_WEBP && function_exists('imagecreatefromwebp')) {
        $src = @imagecreatefromwebp($absolutePath);
    }
    if (!$src) {
        return $imageUrl;
    }

    $target = 3000;
    $scale = max($target / $width, $target / $height);
    $scaledW = (int) ceil($width * $scale);
    $scaledH = (int) ceil($height * $scale);
    $tmp = imagecreatetruecolor($scaledW, $scaledH);
    if (!$tmp) {
        return $imageUrl;
    }
    imagecopyresampled($tmp, $src, 0, 0, 0, 0, $scaledW, $scaledH, $width, $height);

    $dst = imagecreatetruecolor($target, $target);
    if (!$dst) {
        return $imageUrl;
    }
    $srcX = (int) floor(($scaledW - $target) / 2);
    $srcY = (int) floor(($scaledH - $target) / 2);
    imagecopyresampled($dst, $tmp, 0, 0, $srcX, $srcY, $target, $target, $target, $target);

    $outDir = dirname(__DIR__) . '/assets/podcast';
    if (!is_dir($outDir)) {
        @mkdir($outDir, 0755, true);
    }
    $hashBase = $relativePath . '|' . (string) @filemtime($absolutePath) . '|' . $width . 'x' . $height . '|feed3000';
    $fileName = 'feed_' . substr(sha1($hashBase), 0, 20) . '.jpg';
    $outAbsolute = $outDir . '/' . $fileName;
    $ok = @imagejpeg($dst, $outAbsolute, 90);

    if (!$ok) {
        return $imageUrl;
    }
    $check = @getimagesize($outAbsolute);
    if (!is_array($check) || (int) ($check[0] ?? 0) !== 3000 || (int) ($check[1] ?? 0) !== 3000) {
        @unlink($outAbsolute);
        return $imageUrl;
    }

    $base = rtrim($baseUrl, '/');
    return ($base !== '' ? $base : '') . '/assets/podcast/' . rawurlencode($fileName);
}

function nammu_generate_podcast_feed(string $baseUrl, array $config, string $selfPath = '/podcast.xml'): string
{
    $baseUrl = rtrim($baseUrl, '/');
    $siteTitle = trim((string) ($config['site_name'] ?? 'Nammu Blog'));
    $siteDescription = trim((string) (($config['social']['default_description'] ?? '') ?: ''));
    $siteLang = trim((string) ($config['site_lang'] ?? 'es'));
    $siteAuthor = trim((string) ($config['site_author'] ?? ''));
    $ownerEmail = trim((string) ($config['mailing']['gmail_address'] ?? ''));
    $social = $config['social'] ?? [];
    $homeImage = nammu_resolve_asset((string) ($social['home_image'] ?? ''), $baseUrl);
    $podcastHomeImage = nammu_resolve_asset((string) ($social['podcast_image'] ?? ''), $baseUrl);
    if ($podcastHomeImage === '') {
        $podcastHomeImage = $homeImage;
    }
    $podcastHomeImageFeed = nammu_prepare_podcast_feed_artwork((string) $podcastHomeImage, $baseUrl);
    if ($podcastHomeImageFeed === '') {
        $podcastHomeImageFeed = $podcastHomeImage;
    }
    $podcastCategoryOptions = ['Arts', 'Business', 'Comedy', 'Education', 'Fiction', 'Government', 'History', 'Health & Fitness', 'Kids & Family', 'Leisure', 'Music', 'News', 'Religion & Spirituality', 'Science', 'Society & Culture', 'Sports', 'Technology', 'True Crime', 'TV & Film'];
    $podcastCategory = trim((string) ($social['podcast_category'] ?? 'Technology'));
    if (!in_array($podcastCategory, $podcastCategoryOptions, true)) {
        $podcastCategory = 'Technology';
    }
    $podcastCategoryEsc = htmlspecialchars($podcastCategory, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $items = nammu_collect_podcast_items(dirname(__DIR__) . '/content', $baseUrl);
    $channelLink = $baseUrl !== '' ? $baseUrl . '/podcast' : '/podcast';
    $lastBuild = gmdate(DATE_RSS, !empty($items) ? (int) $items[0]['timestamp'] : time());
    $titleEsc = htmlspecialchars($siteTitle !== '' ? $siteTitle : 'Podcast', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $descEsc = htmlspecialchars($siteDescription, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $authorEsc = htmlspecialchars($siteAuthor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $langEsc = htmlspecialchars($siteLang !== '' ? $siteLang : 'es', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $ownerNameEsc = $authorEsc !== '' ? $authorEsc : $titleEsc;
    $ownerEmailEsc = htmlspecialchars($ownerEmail, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    $itemsXml = [];
    foreach ($items as $item) {
        $itemTitle = htmlspecialchars((string) ($item['title'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $itemDescription = htmlspecialchars((string) ($item['description'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $pubDate = gmdate(DATE_RSS, (int) $item['timestamp']);
        $guid = 'podcast:' . md5((string) ($item['filename'] ?? $item['audio']));
        $itemLinkEsc = htmlspecialchars((string) ($item['page_url'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $itemLinkTag = $itemLinkEsc !== '' ? "\n      <link>{$itemLinkEsc}</link>" : '';
        $audioUrl = htmlspecialchars((string) ($item['audio'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $audioLength = htmlspecialchars((string) ($item['audio_length'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $durationEsc = htmlspecialchars((string) nammu_podcast_duration_to_seconds((string) ($item['audio_duration'] ?? '')), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $itemImage = (string) ($item['image'] ?? '');
        $itemImageFeed = nammu_prepare_podcast_feed_artwork($itemImage, $baseUrl);
        if ($itemImageFeed === '') {
            $itemImageFeed = $itemImage;
        }
        $imageUrl = htmlspecialchars($itemImageFeed, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $imageTag = $imageUrl !== '' ? "\n      <itunes:image href=\"{$imageUrl}\" />" : '';
        $itemsXml[] = <<<XML
    <item>
      <title>{$itemTitle}</title>
      <description>{$itemDescription}</description>{$itemLinkTag}
      <pubDate>{$pubDate}</pubDate>
      <guid isPermaLink="false">{$guid}</guid>
      <enclosure url="{$audioUrl}" length="{$audioLength}" type="audio/mpeg" />
      <itunes:duration>{$durationEsc}</itunes:duration>
      <itunes:explicit>false</itunes:explicit>{$imageTag}
    </item>
XML;
    }
    $itemsBlock = implode("\n", $itemsXml);
    $itunesImageTag = $podcastHomeImageFeed !== '' ? "\n    <itunes:image href=\"" . htmlspecialchars((string) $podcastHomeImageFeed, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "\" />" : '';
    $ownerEmailTag = $ownerEmailEsc !== '' ? "<itunes:email>{$ownerEmailEsc}</itunes:email>" : "<itunes:email></itunes:email>";
    $selfUrl = htmlspecialchars($baseUrl !== '' ? $baseUrl . '/' . ltrim($selfPath, '/') : '/' . ltrim($selfPath, '/'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<rss version="2.0" xmlns:itunes="http://www.itunes.com/dtds/podcast-1.0.dtd" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:atom="http://www.w3.org/2005/Atom">
  <channel>
    <title>{$titleEsc}</title>
    <description>{$descEsc}</description>
    <link>{$channelLink}</link>
    <atom:link href="{$selfUrl}" rel="self" type="application/rss+xml" />
    <language>{$langEsc}</language>
    <lastBuildDate>{$lastBuild}</lastBuildDate>
    <itunes:author>{$authorEsc}</itunes:author>{$itunesImageTag}
    <itunes:category text="{$podcastCategoryEsc}" />
    <itunes:explicit>false</itunes:explicit>
    <itunes:owner>
      <itunes:name>{$ownerNameEsc}</itunes:name>
      {$ownerEmailTag}
    </itunes:owner>
{$itemsBlock}
  </channel>
</rss>
XML;
}

function nammu_slugify_label(string $text): string
{
    $text = trim($text);
    if ($text === '') {
        return '';
    }
    $text = mb_strtolower($text, 'UTF-8');
    if (function_exists('iconv')) {
        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
        if ($converted !== false) {
            $text = $converted;
        }
    }
    $text = preg_replace('/[^a-z0-9]+/i', '-', $text) ?? '';
    $text = trim($text, '-');
    return $text;
}

/**
 * @return string[]
 */
function nammu_parse_related_slugs_input(string $raw): array
{
    $raw = trim($raw);
    if ($raw === '') {
        return [];
    }
    $parts = preg_split('/[\r\n,;]+/', $raw) ?: [];
    $slugs = [];
    foreach ($parts as $part) {
        $candidate = trim((string) $part);
        if ($candidate === '') {
            continue;
        }
        if (preg_match('#^https?://#i', $candidate)) {
            $parsedPath = parse_url($candidate, PHP_URL_PATH);
            if (is_string($parsedPath) && $parsedPath !== '') {
                $candidate = $parsedPath;
            }
        }
        $candidate = ltrim($candidate, '/');
        $normalized = '';
        if (preg_match('#^itinerarios/(.+)$#i', $candidate, $match) === 1) {
            $path = trim((string) $match[1], '/');
            $segments = array_values(array_filter(explode('/', $path), static function (string $segment): bool {
                return trim($segment) !== '';
            }));
            $itinerarySlug = isset($segments[0]) ? nammu_slugify_label((string) $segments[0]) : '';
            if ($itinerarySlug !== '') {
                $normalized = 'itinerarios/' . $itinerarySlug;
                if (isset($segments[1])) {
                    $topicSlug = nammu_slugify_label((string) $segments[1]);
                    if ($topicSlug !== '') {
                        $normalized .= '/' . $topicSlug;
                    }
                }
            }
        } elseif (preg_match('#^podcast/(.+)$#i', $candidate, $match) === 1) {
            $podcastSlug = nammu_slugify_label(trim((string) $match[1], '/'));
            if ($podcastSlug !== '') {
                $normalized = 'podcast/' . $podcastSlug;
            }
        } else {
            $normalized = nammu_slugify_label($candidate);
        }
        if ($normalized === '' || isset($slugs[$normalized])) {
            continue;
        }
        $slugs[$normalized] = true;
    }
    // Las claves numéricas (p. ej. «2026») pasan a ser enteros: devolverlas siempre como texto.
    return array_map('strval', array_keys($slugs));
}

/**
 * @param Post[] $posts
 * @return array<string, array{name:string, posts:Post[], count:int}>
 */
function nammu_collect_categories_from_posts(array $posts): array
{
    $categories = [];
    $uncategorizedName = 'Sin Categoría';
    foreach ($posts as $post) {
        if (!$post instanceof Post) {
            continue;
        }
        $category = trim($post->getCategory());
        if ($category === '') {
            $category = $uncategorizedName;
        }
        $slug = nammu_slugify_label($category);
        if ($slug === '') {
            continue;
        }
        if (!isset($categories[$slug])) {
            $categories[$slug] = [
                'name' => $category,
                'posts' => [],
                'count' => 0,
                'latest_timestamp' => null,
                'latest_image' => null,
            ];
        }
        $categories[$slug]['posts'][] = $post;
        $categories[$slug]['count']++;

        $date = $post->getDate();
        $timestamp = $date ? $date->getTimestamp() : null;
        if ($timestamp === null) {
            $raw = $post->getRawDate();
            if ($raw) {
                $timestamp = strtotime($raw) ?: null;
            }
        }
        $timestamp ??= 0;
        if ($categories[$slug]['latest_timestamp'] === null || $timestamp >= $categories[$slug]['latest_timestamp']) {
            $categories[$slug]['latest_timestamp'] = $timestamp;
            $categories[$slug]['latest_image'] = $post->getImage();
        }
    }

    foreach ($categories as $slug => &$data) {
        unset($data['latest_timestamp']);
    }
    unset($data);

    return $categories;
}

function nammu_publish_scheduled_posts(string $contentDir): int
{
    $files = glob(rtrim($contentDir, '/') . '/*.md') ?: [];
    $now = time();
    $published = 0;

    foreach ($files as $file) {
        if (!is_file($file)) {
            continue;
        }
        $fp = @fopen($file, 'c+');
        if ($fp === false) {
            continue;
        }
        if (!flock($fp, LOCK_EX)) {
            fclose($fp);
            continue;
        }
        rewind($fp);
        $raw = stream_get_contents($fp);
        if ($raw === false) {
            flock($fp, LOCK_UN);
            fclose($fp);
            continue;
        }
        if (!preg_match('/^---\\s*\\R(.*?)\\R---\\s*\\R?(.*)$/s', $raw, $matches)) {
            flock($fp, LOCK_UN);
            fclose($fp);
            continue;
        }
        $metaRaw = $matches[1];
        $body = $matches[2] ?? '';
        $lines = preg_split('/\\R/', $metaRaw) ?: [];
        $meta = [];
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            if (!str_contains($line, ':')) {
                continue;
            }
            [$key, $value] = explode(':', $line, 2);
            $meta[trim($key)] = trim($value);
        }
        $status = strtolower($meta['Status'] ?? '');
        $template = strtolower($meta['Template'] ?? 'post');
        $publishAt = $meta['PublishAt'] ?? '';
        if ($status !== 'draft' || $publishAt === '') {
            flock($fp, LOCK_UN);
            fclose($fp);
            continue;
        }
        $publishTimestamp = strtotime($publishAt);
        if ($publishTimestamp === false || $publishTimestamp > $now) {
            flock($fp, LOCK_UN);
            fclose($fp);
            continue;
        }
        $publishDate = date('Y-m-d', $publishTimestamp);
        $updatedLines = [];
        $statusSet = false;
        $dateSet = false;
        foreach ($lines as $line) {
            if (!str_contains($line, ':')) {
                $updatedLines[] = $line;
                continue;
            }
            [$key, $value] = explode(':', $line, 2);
            $key = trim($key);
            if ($key === 'PublishAt') {
                continue;
            }
            if ($key === 'Status') {
                $updatedLines[] = 'Status: published';
                $statusSet = true;
                continue;
            }
            if ($key === 'Date') {
                $updatedLines[] = 'Date: ' . $publishDate;
                $dateSet = true;
                continue;
            }
            $updatedLines[] = $line;
        }
        if (!$statusSet) {
            $updatedLines[] = 'Status: published';
        }
        if (!$dateSet) {
            $updatedLines[] = 'Date: ' . $publishDate;
        }
        $updatedMeta = implode("\n", $updatedLines);
        $newContent = "---\n" . $updatedMeta . "\n---\n" . ltrim($body);
        $saved = false;
        if ($newContent !== $raw) {
            rewind($fp);
            if (ftruncate($fp, 0) && fwrite($fp, $newContent) !== false) {
                fflush($fp);
                @chmod($file, 0664);
                $saved = true;
            }
        }
        flock($fp, LOCK_UN);
        fclose($fp);
        if ($saved) {
            $published++;
            $slug = basename($file, '.md');
            $payload = [
                'filename' => basename($file),
                'slug' => $slug,
                'title' => $meta['Title'] ?? $slug,
                'description' => $meta['Description'] ?? '',
                'image' => $meta['Image'] ?? '',
                'audio' => $meta['Audio'] ?? '',
                'template' => $template,
                'published_at' => date('Y-m-d H:i', $publishTimestamp),
            ];
            nammu_handle_scheduled_post_notifications($payload);
        }
    }

    return $published;
}

function nammu_scheduled_notifications_file(): string
{
    return __DIR__ . '/../config/scheduled-notifications.json';
}

function nammu_scheduled_notifications_lock_file(): string
{
    return nammu_scheduled_notifications_file() . '.lock';
}

function nammu_open_scheduled_notifications_lock(bool $blocking = false)
{
    $file = nammu_scheduled_notifications_lock_file();
    nammu_ensure_directory(dirname($file));
    $handle = @fopen($file, 'c');
    if (!is_resource($handle)) {
        return null;
    }
    $operation = LOCK_EX;
    if (!$blocking) {
        $operation |= LOCK_NB;
    }
    if (!@flock($handle, $operation)) {
        fclose($handle);
        return null;
    }
    return $handle;
}

function nammu_close_scheduled_notifications_lock($handle): void
{
    if (is_resource($handle)) {
        @flock($handle, LOCK_UN);
        fclose($handle);
    }
}

function nammu_load_scheduled_notifications(): array
{
    $file = nammu_scheduled_notifications_file();
    if (!is_file($file)) {
        return [];
    }
    $raw = file_get_contents($file);
    if ($raw === false) {
        return [];
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function nammu_save_scheduled_notifications(array $queue): void
{
    $file = nammu_scheduled_notifications_file();
    $json = json_encode(array_values($queue), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if (is_string($json)) {
        nammu_atomic_write_file($file, $json);
    }
}

function nammu_enqueue_scheduled_notification(array $payload): void
{
    $lock = nammu_open_scheduled_notifications_lock(true);
    $queue = nammu_load_scheduled_notifications();
    $dedupeKey = trim((string) ($payload['dedupe_key'] ?? ''));
    if ($dedupeKey !== '') {
        foreach ($queue as $existing) {
            if (trim((string) ($existing['dedupe_key'] ?? '')) === $dedupeKey) {
                nammu_close_scheduled_notifications_lock($lock);
                return;
            }
        }
    } else {
        $filename = $payload['filename'] ?? '';
        if ($filename !== '') {
            foreach ($queue as $existing) {
                if (($existing['filename'] ?? '') === $filename) {
                    nammu_close_scheduled_notifications_lock($lock);
                    return;
                }
            }
        }
    }
    $queue[] = $payload;
    nammu_save_scheduled_notifications($queue);
    nammu_close_scheduled_notifications_lock($lock);
}

function nammu_handle_scheduled_post_notifications(array $payload): void
{
    if (!nammu_try_send_scheduled_post_notifications($payload)) {
        nammu_enqueue_scheduled_notification($payload);
    }
}

function nammu_try_send_scheduled_post_notifications(array $payload): bool
{
    if (strtolower(trim((string) ($payload['notification_kind'] ?? ''))) === 'mailing_batch') {
        if (!function_exists('admin_try_send_queued_mailing_batch')) {
            return false;
        }
        $result = admin_try_send_queued_mailing_batch($payload);
        if (!empty($result['ok'])) {
            return true;
        }
        return false;
    }
    $template = strtolower((string) ($payload['template'] ?? 'post'));
    $mailingOnly = !empty($payload['mailing_only']);
    $requiredAdmin = function_exists('admin_maybe_auto_post_to_social_networks')
        && function_exists('admin_maybe_enqueue_push_notification')
        && function_exists('get_settings')
        && function_exists('admin_is_mailing_ready')
        && function_exists('admin_mailing_recipients_for_type')
        && function_exists('admin_schedule_mailing_broadcast')
        && function_exists('admin_public_post_url')
        && function_exists('admin_public_asset_url');
    if (!$requiredAdmin) {
        return false;
    }

    $filename = (string) ($payload['filename'] ?? '');
    $slug = (string) ($payload['slug'] ?? '');
    $title = (string) ($payload['title'] ?? $slug);
    $description = (string) ($payload['description'] ?? '');
    $image = (string) ($payload['image'] ?? '');
    $audio = (string) ($payload['audio'] ?? '');
    $indexnowUrls = [];
    if (!$mailingOnly && $template === 'podcast') {
        if ($slug !== '' && function_exists('admin_public_podcast_url')) {
            $podcastUrl = admin_public_podcast_url($slug);
            if ($podcastUrl !== '') {
                $indexnowUrls[] = $podcastUrl;
            }
        }
    } elseif (!$mailingOnly) {
        $link = $slug !== '' ? admin_public_post_url($slug) : '';
        if ($link !== '') {
            $indexnowUrls[] = $link;
        }
    }
    if (!$mailingOnly && !empty($indexnowUrls) && function_exists('admin_maybe_send_indexnow')) {
        $indexnowBase = function_exists('admin_base_url') ? rtrim((string) admin_base_url(), '/') : '';
        if ($indexnowBase !== '') {
            $indexnowUrls[] = $indexnowBase . '/';
            $indexnowUrls[] = $indexnowBase . '/sitemap.xml';
        }
        admin_maybe_send_indexnow(array_values(array_unique($indexnowUrls)));
    }
    if (!$mailingOnly && $template === 'page') {
        return true;
    }

    if (!$mailingOnly && $filename !== '') {
        if ($template === 'podcast') {
            $podcastUrl = ($slug !== '' && function_exists('admin_public_podcast_url')) ? admin_public_podcast_url($slug) : '';
            $imageUrl = admin_public_asset_url($image);
            if ($podcastUrl !== '') {
                admin_maybe_auto_post_to_social_networks($filename, $title, $description, $image, $podcastUrl, $imageUrl);
            }
        } else {
            $imageUrl = admin_public_asset_url($image);
            admin_maybe_auto_post_to_social_networks($filename, $title, $description, $image, '', $imageUrl);
        }
    }

    $settings = get_settings();
    $mailing = $settings['mailing'] ?? [];
    $mailingQueuedBatches = 0;
    $mailingQueuedRecipients = 0;
    if ($template === 'podcast') {
        $audioUrl = admin_public_asset_url($audio);
        if (($mailing['auto_podcast'] ?? 'off') === 'on' && admin_is_mailing_ready($settings)) {
            $subscribers = admin_mailing_recipients_for_type('podcast', $settings);
            if (!empty($subscribers) && $audioUrl !== '') {
                $mailingResult = admin_schedule_mailing_broadcast('podcast', $subscribers, [
                    'filename' => $filename,
                    'slug' => $slug,
                    'title' => $title,
                    'description' => $description,
                    'image' => $image,
                    'audio' => $audio,
                    'template' => 'podcast',
                ]);
                $mailingQueuedBatches = (int) ($mailingResult['queued_batches'] ?? 0);
                $mailingQueuedRecipients = (int) ($mailingResult['queued_recipients'] ?? 0);
            }
        }
    } else {
        $link = $slug !== '' ? admin_public_post_url($slug) : '';
        if (($mailing['auto_posts'] ?? 'off') === 'on' && admin_is_mailing_ready($settings)) {
            $subscribers = admin_mailing_recipients_for_type('posts', $settings);
            if (!empty($subscribers) && $link !== '') {
                $mailingResult = admin_schedule_mailing_broadcast('post', $subscribers, [
                    'filename' => $filename,
                    'slug' => $slug,
                    'title' => $title,
                    'description' => $description,
                    'image' => $image,
                    'template' => 'single',
                ]);
                $mailingQueuedBatches = (int) ($mailingResult['queued_batches'] ?? 0);
                $mailingQueuedRecipients = (int) ($mailingResult['queued_recipients'] ?? 0);
            }
        }
        if (!$mailingOnly && $link !== '') {
            admin_maybe_enqueue_push_notification('post', $title, $description, $link, $image);
        }
    }
    if (function_exists('admin_maintenance_trace')) {
        admin_maintenance_trace([
            'scope' => 'scheduled_notifications',
            'event' => 'dispatched',
            'slug' => $slug,
            'template' => $template,
            'mailing_queued_batches' => $mailingQueuedBatches,
            'mailing_queued_recipients' => $mailingQueuedRecipients,
        ]);
    }

    return true;
}

function nammu_process_scheduled_notifications_queue(): array
{
    $lock = nammu_open_scheduled_notifications_lock(false);
    if ($lock === null) {
        $queue = nammu_load_scheduled_notifications();
        return ['processed' => 0, 'remaining' => count($queue), 'locked' => true];
    }
    try {
        $queue = nammu_load_scheduled_notifications();
        if (empty($queue)) {
            return ['processed' => 0, 'remaining' => 0];
        }
        $remaining = [];
        $mailingRetryQueue = [];
        $processed = 0;
        $mailingBatchProcessed = 0;
        foreach ($queue as $payload) {
            $payload = is_array($payload) ? $payload : [];
            $isMailingBatch = strtolower(trim((string) ($payload['notification_kind'] ?? ''))) === 'mailing_batch';
            if ($isMailingBatch && $mailingBatchProcessed >= 1) {
                $remaining[] = $payload;
                continue;
            }
            if ($isMailingBatch && function_exists('admin_try_send_queued_mailing_batch')) {
                $result = admin_try_send_queued_mailing_batch($payload);
                $processed++;
                $mailingBatchProcessed++;
                $failedRecipients = is_array($result['failed_recipients'] ?? null) ? array_values($result['failed_recipients']) : [];
                if (!empty($failedRecipients)) {
                    $payload['recipients'] = $failedRecipients;
                    $payload['attempts'] = (int) (($payload['attempts'] ?? 0)) + 1;
                    $payload['last_error'] = (string) ($result['error'] ?? ('Mailing batch retry #' . $payload['attempts']));
                    $payload['last_attempt_at'] = gmdate(DATE_ATOM);
                    // Do not let one transient recipient failure block later batches from the same campaign.
                    $mailingRetryQueue[] = $payload;
                }
                continue;
            }
            if (nammu_try_send_scheduled_post_notifications($payload)) {
                $processed++;
                continue;
            }
            $remaining[] = $payload;
        }
        if (!empty($mailingRetryQueue)) {
            array_push($remaining, ...$mailingRetryQueue);
        }
        nammu_save_scheduled_notifications($remaining);
        return ['processed' => $processed, 'remaining' => count($remaining)];
    } finally {
        nammu_close_scheduled_notifications_lock($lock);
    }
}

function nammu_letter_key_from_title(string $title): string
{
    $title = trim($title);
    if ($title === '') {
        return '#';
    }
    $firstChar = mb_substr($title, 0, 1, 'UTF-8');
    $upper = mb_strtoupper($firstChar, 'UTF-8');
    $mapping = [
        'Á' => 'A',
        'À' => 'A',
        'Â' => 'A',
        'Ã' => 'A',
        'Ä' => 'A',
        'Å' => 'A',
        'É' => 'E',
        'È' => 'E',
        'Ê' => 'E',
        'Ë' => 'E',
        'Í' => 'I',
        'Ì' => 'I',
        'Î' => 'I',
        'Ï' => 'I',
        'Ó' => 'O',
        'Ò' => 'O',
        'Ô' => 'O',
        'Õ' => 'O',
        'Ö' => 'O',
        'Ú' => 'U',
        'Ù' => 'U',
        'Û' => 'U',
        'Ü' => 'U',
        'Ý' => 'Y',
    ];
    $upper = strtr($upper, $mapping);
    if ($upper === 'Ñ') {
        return 'Ñ';
    }
    if (preg_match('/^[A-Z]$/u', $upper)) {
        return $upper;
    }
    return '#';
}

function nammu_letter_slug(string $letter): string
{
    return $letter === '#' ? 'otros' : strtolower($letter);
}

function nammu_letter_from_slug(string $slug): string
{
    $slug = strtolower($slug);
    if ($slug === 'otros') {
        return '#';
    }
    $char = mb_substr($slug, 0, 1, 'UTF-8');
    $upper = mb_strtoupper($char, 'UTF-8');
    return $upper !== '' ? $upper : '#';
}

function nammu_letter_display_name(string $letter): string
{
    return $letter === '#' ? 'Otros' : $letter;
}

/**
 * @template T
 * @param array<int, T> $items
 * @param callable|null $formatter
 * @return array<string, array<mixed>>
 */
function nammu_group_items_by_letter(array $items, ?callable $formatter = null): array
{
    $groups = [];
    foreach ($items as $item) {
        $title = '';
        if ($item instanceof Post) {
            $title = $item->getTitle();
        } elseif (is_array($item) && isset($item['title'])) {
            $title = (string) $item['title'];
        } elseif (is_object($item) && method_exists($item, 'getTitle')) {
            $title = (string) $item->getTitle();
        }
        $letter = nammu_letter_key_from_title($title);
        if (!isset($groups[$letter])) {
            $groups[$letter] = [];
        }
        $groups[$letter][] = $formatter ? $formatter($item) : $item;
    }

    return nammu_sort_letter_groups($groups);
}

/**
 * @param array<string, array<mixed>> $groups
 * @return array<string, array<mixed>>
 */
function nammu_sort_letter_groups(array $groups): array
{
    $keys = array_keys($groups);
    usort($keys, static function (string $a, string $b): int {
        return nammu_letter_sort_weight($a) <=> nammu_letter_sort_weight($b);
    });
    $sorted = [];
    foreach ($keys as $key) {
        $sorted[$key] = $groups[$key];
    }
    return $sorted;
}

function nammu_letter_sort_weight(string $letter): int
{
    if ($letter === '#') {
        return 1000;
    }
    if ($letter === 'Ñ') {
        return ord('N') + 1;
    }
    $char = $letter[0] ?? 'Z';
    $ord = ord($char);
    if ($ord < ord('A') || $ord > ord('Z')) {
        return 900;
    }
    return $ord;
}

/*
 * Progreso de itinerarios sin cookies.
 *
 * El avance del alumno (temas leídos y autoevaluaciones superadas) viaja en un token firmado con HMAC que el
 * servidor emite en cada página y añade a los enlaces entre temas (parámetro ?p=). El navegador lo guarda además
 * en localStorage para retomar el itinerario otro día. No hay cookie: nada viaja solo con cada petición ni
 * identifica al alumno; el token sólo dice qué pasos de un itinerario concreto se han completado y no se puede
 * falsificar sin la clave del sitio.
 */
function nammu_itinerary_progress_param(): string
{
    return 'p';
}

function nammu_itinerary_progress_secret(): string
{
    return hash_hmac('sha256', 'itinerary-progress-v1', nammu_mailing_secret());
}

function nammu_itinerary_progress_normalize(array $progress): array
{
    $normalized = ['visited' => [], 'passed' => []];
    foreach (['visited', 'passed'] as $key) {
        $seen = [];
        foreach ((array) ($progress[$key] ?? []) as $value) {
            $item = trim((string) $value);
            if ($item !== '' && !isset($seen[$item])) {
                $seen[$item] = true;
            }
        }
        $normalized[$key] = array_keys($seen);
    }
    return $normalized;
}

function nammu_itinerary_progress_token(string $slug, array $progress): string
{
    $progress = nammu_itinerary_progress_normalize($progress);
    $payload = json_encode([
        'i' => $slug,
        'v' => $progress['visited'],
        'p' => $progress['passed'],
        't' => time(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($payload)) {
        return '';
    }
    $encoded = nammu_base64url_encode($payload);
    $signature = nammu_base64url_encode(hash_hmac('sha256', $encoded, nammu_itinerary_progress_secret(), true));
    return $encoded . '.' . $signature;
}

function nammu_itinerary_progress_from_token(string $slug, ?string $token): array
{
    $empty = ['visited' => [], 'passed' => []];
    $token = trim((string) $token);
    if ($token === '' || strlen($token) > 8192 || substr_count($token, '.') !== 1) {
        return $empty;
    }
    [$encoded, $signature] = explode('.', $token, 2);
    if ($encoded === '' || $signature === '') {
        return $empty;
    }
    $expected = nammu_base64url_encode(hash_hmac('sha256', $encoded, nammu_itinerary_progress_secret(), true));
    if (!hash_equals($expected, $signature)) {
        return $empty;
    }
    $decoded = json_decode(nammu_base64url_decode($encoded), true);
    if (!is_array($decoded) || trim((string) ($decoded['i'] ?? '')) !== $slug) {
        return $empty;
    }
    return nammu_itinerary_progress_normalize([
        'visited' => (array) ($decoded['v'] ?? []),
        'passed' => (array) ($decoded['p'] ?? []),
    ]);
}

function nammu_itinerary_progress_request_token(): string
{
    $param = nammu_itinerary_progress_param();
    $token = $_POST[$param] ?? ($_GET[$param] ?? '');
    return is_string($token) ? trim($token) : '';
}

function nammu_get_itinerary_progress(string $slug, ?string $token = null): array
{
    return nammu_itinerary_progress_from_token($slug, $token ?? nammu_itinerary_progress_request_token());
}

function nammu_itinerary_url_with_progress(string $url, string $token): string
{
    $token = trim($token);
    if ($token === '' || $url === '') {
        return $url;
    }
    $separator = str_contains($url, '?') ? '&' : '?';
    return $url . $separator . nammu_itinerary_progress_param() . '=' . rawurlencode($token);
}

/**
 * Decide si el alumno puede abrir un tema según el modo del itinerario y su progreso verificado.
 *
 * @param string[] $orderedSlugs   slugs de los temas en orden
 * @param string[] $topicsWithTest slugs de los temas que tienen autoevaluación
 */
function nammu_itinerary_step_gate(array $orderedSlugs, string $topicSlug, string $usageLogic, array $progress, bool $presentationHasQuiz, array $topicsWithTest): array
{
    $progress = nammu_itinerary_progress_normalize($progress);
    $visited = array_flip($progress['visited']);
    $passed = array_flip($progress['passed']);
    if ($usageLogic !== 'sequential' && $usageLogic !== 'assessment') {
        return ['allowed' => true, 'required' => ''];
    }
    if (isset($visited[$topicSlug]) || isset($passed[$topicSlug])) {
        return ['allowed' => true, 'required' => ''];
    }
    $index = array_search($topicSlug, $orderedSlugs, true);
    if ($index === false) {
        return ['allowed' => true, 'required' => ''];
    }
    $previous = $index > 0 ? (string) $orderedSlugs[$index - 1] : '__presentation';
    if (!isset($visited[$previous]) && !isset($passed[$previous])) {
        return ['allowed' => false, 'required' => $previous];
    }
    if ($usageLogic === 'assessment') {
        $previousHasTest = $previous === '__presentation' ? $presentationHasQuiz : in_array($previous, $topicsWithTest, true);
        if ($previousHasTest && !isset($passed[$previous])) {
            return ['allowed' => false, 'required' => $previous];
        }
    }
    return ['allowed' => true, 'required' => ''];
}

/**
 * Corrige una autoevaluación en el servidor. $answers es un mapa índice de pregunta => índices de respuesta marcados
 * (índices originales del test, no del orden barajado). Una pregunta cuenta como acertada si el conjunto marcado
 * coincide exactamente con el de respuestas correctas.
 */
function nammu_itinerary_grade_quiz(array $quiz, array $answers): array
{
    $questions = array_values((array) ($quiz['questions'] ?? []));
    $total = count($questions);
    if ($total === 0) {
        return ['correct' => 0, 'total' => 0, 'minimum' => 0, 'passed' => false];
    }
    $minimum = (int) ($quiz['minimum_correct'] ?? $total);
    $minimum = max(1, min($total, $minimum));
    $correct = 0;
    foreach ($questions as $questionIndex => $question) {
        $expected = [];
        foreach (array_values((array) ($question['answers'] ?? [])) as $answerIndex => $answer) {
            if (!empty($answer['correct'])) {
                $expected[] = (int) $answerIndex;
            }
        }
        $given = [];
        foreach ((array) ($answers[$questionIndex] ?? []) as $value) {
            if (is_numeric($value)) {
                $given[(int) $value] = true;
            }
        }
        $given = array_keys($given);
        sort($expected);
        sort($given);
        if ($expected === $given) {
            $correct++;
        }
    }
    return ['correct' => $correct, 'total' => $total, 'minimum' => $minimum, 'passed' => $correct >= $minimum];
}

function nammu_render_header_buttons(array $options): string
{
    $accent = (string) ($options['accent'] ?? '#0a4c8a');
    $config = nammu_load_config();
    $searchUrl = (string) ($options['search_url'] ?? '/buscar.php');
    $homeUrl = (string) ($options['home_url'] ?? '');
    if ($homeUrl === '') {
        if ($searchUrl !== '' && str_ends_with($searchUrl, '/buscar.php')) {
            $base = substr($searchUrl, 0, -strlen('/buscar.php'));
            $homeUrl = $base === '' ? '/' : $base . '/';
        } else {
            $homeUrl = '/';
        }
    }
    $categoriesUrl = (string) ($options['categories_url'] ?? '/categorias');
    $itinerariesUrl = (string) ($options['itineraries_url'] ?? '/itinerarios');
    $podcastUrl = (string) ($options['podcast_url'] ?? '/podcast');
    $blogUrl = (string) ($options['blog_url'] ?? (($homeUrl !== '' ? rtrim($homeUrl, '/') : '') . '/blog'));
    $lettersUrl = (string) ($options['letters_url'] ?? ($GLOBALS['lettersIndexUrl'] ?? '/letras'));
    $newslettersUrl = (string) ($options['newsletters_url'] ?? ($GLOBALS['newslettersIndexUrl'] ?? '/newsletters'));
    $actualityUrl = (string) ($options['actuality_url'] ?? (($homeUrl !== '' ? rtrim($homeUrl, '/') : '') . nammu_fediverse_profile_alias_path($config, $homeUrl)));
    $avisosUrl = (string) ($options['avisos_url'] ?? '/avisos');
    $postalUrl = (string) ($options['postal_url'] ?? '/correos');
    $postalLogoSvg = (string) ($options['postal_svg'] ?? '');
    $hasCategories = !empty($options['has_categories']);
    $hasItineraries = !empty($options['has_itineraries']);
    $hasPodcast = !empty($options['has_podcast']);
    $isDictionaryMode = false;
    if (array_key_exists('is_dictionary_mode', $options)) {
        $isDictionaryMode = !empty($options['is_dictionary_mode']);
    } else {
        $isDictionaryMode = (($config['sort_order'] ?? 'date') === 'alpha');
    }
    $showLetters = array_key_exists('show_letters', $options)
        ? !empty($options['show_letters'])
        : ($isDictionaryMode && $lettersUrl !== '');
    $hasNewsletters = !empty($options['has_newsletters'] ?? ($GLOBALS['hasNewsletters'] ?? $GLOBALS['has_newsletters'] ?? false));
    $socialRssConfig = is_array($config['social_rss'] ?? null) ? $config['social_rss'] : [];
    $hasActuality = array_key_exists('has_actuality', $options)
        ? !empty($options['has_actuality'])
        : (function_exists('nammu_actuality_has_content') ? nammu_actuality_has_content($config) : (trim((string) ($socialRssConfig['feeds'] ?? '')) !== ''));
    $subscriptionEnabled = !empty($options['subscription_enabled']);
    $postalEnabled = !empty($options['postal_enabled']);
    $subscriptionLabel = function_exists('nammu_public_subscription_menu_label')
        ? nammu_public_subscription_menu_label($hasNewsletters)
        : ($hasNewsletters ? 'Suscripción a Avisos y Newsletter' : 'Suscripción a Avisos');

    $items = [];
    $items[] = [
        'label' => 'Portada',
        'href' => $homeUrl,
        'svg' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M3 11.5L12 4L21 11.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1v-8.5Z" stroke="#fff" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/></svg>',
    ];
    $items[] = [
        'label' => 'Blog',
        'href' => $blogUrl,
        'svg' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><rect x="5" y="4" width="14" height="16" rx="2" stroke="#fff" stroke-width="2"/><path d="M8 9H16M8 13H16M8 17H13" stroke="#fff" stroke-width="2" stroke-linecap="round"/></svg>',
    ];
    if ($showLetters) {
        $items[] = [
            'label' => 'Letras',
            'href' => $lettersUrl,
            'svg' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M5 18L9 6H10.5L14.5 18M6.2 14H13.2" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><path d="M16 7H21M16 12H20M16 17H21" stroke="#fff" stroke-width="2" stroke-linecap="round"/></svg>',
        ];
    }
    if ($hasCategories) {
        $items[] = [
            'label' => 'Categorías',
            'href' => $categoriesUrl,
            'svg' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><rect x="4" y="5" width="16" height="14" rx="2" fill="none" stroke="#fff" stroke-width="2"/><line x1="8" y1="9" x2="16" y2="9" stroke="#fff" stroke-width="2"/><line x1="8" y1="13" x2="16" y2="13" stroke="#fff" stroke-width="2"/></svg>',
        ];
    }
    if ($hasPodcast) {
        $items[] = [
            'label' => 'Podcast',
            'href' => $podcastUrl,
            'svg' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><rect x="9" y="3" width="6" height="10" rx="3" stroke="#fff" stroke-width="2"/><path d="M5 11C5 14.866 8.134 18 12 18C15.866 18 19 14.866 19 11" stroke="#fff" stroke-width="2" stroke-linecap="round"/><line x1="12" y1="18" x2="12" y2="22" stroke="#fff" stroke-width="2" stroke-linecap="round"/><line x1="8" y1="22" x2="16" y2="22" stroke="#fff" stroke-width="2" stroke-linecap="round"/></svg>',
        ];
    }
    if ($hasItineraries) {
        $items[] = [
            'label' => 'Itinerarios',
            'href' => $itinerariesUrl,
            'svg' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M4 5H10C11.1046 5 12 5.89543 12 7V19H4C2.89543 19 2 18.1046 2 17V7C2 5.89543 2.89543 5 4 5Z" stroke="#fff" stroke-width="2" stroke-linejoin="round"/><path d="M20 5H14C12.8954 5 12 5.89543 12 7V19H20C21.1046 19 22 18.1046 22 17V7C22 5.89543 21.1046 5 20 5Z" stroke="#fff" stroke-width="2" stroke-linejoin="round"/><line x1="12" y1="7" x2="12" y2="19" stroke="#fff" stroke-width="2" stroke-linecap="round"/></svg>',
        ];
    }
    if ($hasActuality && $actualityUrl !== '') {
        $items[] = [
            'label' => 'Fediverso',
            'href' => $actualityUrl,
            'svg' => function_exists('nammu_fediverse_glyph_svg') ? nammu_fediverse_glyph_svg(18) : '',
            'class' => 'site-header-button-link--fediverse',
        ];
    }
    if ($hasNewsletters) {
        $items[] = [
            'label' => 'Newsletters',
            'href' => $newslettersUrl,
            'svg' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M6 3h9l3 3v15a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1z" stroke="#fff" stroke-width="2"/><path d="M15 3v4h4" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><line x1="8" y1="11" x2="16" y2="11" stroke="#fff" stroke-width="2" stroke-linecap="round"/><line x1="8" y1="15" x2="16" y2="15" stroke="#fff" stroke-width="2" stroke-linecap="round"/></svg>',
        ];
    }
    if ($subscriptionEnabled) {
        $items[] = [
            'label' => $subscriptionLabel,
            'href' => $avisosUrl,
            'svg' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><rect x="3" y="5" width="18" height="14" rx="2" stroke="#fff" stroke-width="2"/><polyline points="3,7 12,13 21,7" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        ];
    }
    if ($postalEnabled && $postalLogoSvg !== '') {
        $items[] = [
            'label' => 'Suscripción a envíos postales',
            'href' => $postalUrl,
            'svg' => $postalLogoSvg,
        ];
    }
    if ($searchUrl !== '') {
        $items[] = [
            'label' => 'Buscar',
            'href' => $searchUrl,
            'svg' => '<svg width="20" height="20" viewBox="0 0 18 18" fill="none" xmlns="http://www.w3.org/2000/svg"><circle cx="8" cy="8" r="6" stroke="#fff" stroke-width="2"/><line x1="12.5" y1="12.5" x2="17" y2="17" stroke="#fff" stroke-width="2" stroke-linecap="round"/></svg>',
        ];
    }
    if (empty($items)) {
        return '';
    }
    $style = '';
    if ($accent !== '') {
        $style = ' style="--nammu-header-button-accent: ' . htmlspecialchars($accent, ENT_QUOTES, 'UTF-8') . '"';
    }
    ob_start(); ?>
    <div class="site-header-buttons"<?= $style ?>>
        <?php foreach ($items as $item): ?>
            <?php $itemClass = trim((string) ($item['class'] ?? '')); ?>
            <a class="site-header-button-link<?= $itemClass !== '' ? ' ' . htmlspecialchars($itemClass, ENT_QUOTES, 'UTF-8') : '' ?>" href="<?= htmlspecialchars($item['href'], ENT_QUOTES, 'UTF-8') ?>" title="<?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?>" aria-label="<?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?>">
                <?= $item['svg'] ?>
            </a>
        <?php endforeach; ?>
    </div>
    <?php
    return (string) ob_get_clean();
}

function nammu_render_standard_header_buttons(array $context = []): string
{
    $theme = is_array($context['theme'] ?? null) ? $context['theme'] : [];
    $colors = is_array($theme['colors'] ?? null) ? $theme['colors'] : [];
    $config = nammu_load_config();
    $baseUrl = (string) ($context['baseUrl'] ?? $context['base_url'] ?? ($GLOBALS['baseUrl'] ?? '/'));
    $baseNormalized = rtrim($baseUrl === '' ? '/' : $baseUrl, '/');
    if ($baseNormalized === '') {
        $baseNormalized = '/';
    }
    $homeUrl = (string) ($context['homeUrl'] ?? $context['home_url'] ?? ($baseNormalized === '/' ? '/' : $baseNormalized . '/'));
    $searchUrl = (string) ($context['searchAction'] ?? $context['search_url'] ?? ($baseNormalized === '/' ? '/buscar.php' : $baseNormalized . '/buscar.php'));
    $categoriesUrl = (string) ($context['categoriesIndexUrl'] ?? $context['categories_url'] ?? ($baseNormalized === '/' ? '/categorias' : $baseNormalized . '/categorias'));
    $itinerariesUrl = (string) ($context['itinerariesIndexUrl'] ?? $context['itineraries_url'] ?? ($GLOBALS['itinerariesIndexUrl'] ?? ($baseNormalized === '/' ? '/itinerarios' : $baseNormalized . '/itinerarios')));
    $podcastUrl = (string) ($context['podcastIndexUrl'] ?? $context['podcast_url'] ?? ($GLOBALS['podcastIndexUrl'] ?? ($baseNormalized === '/' ? '/podcast' : $baseNormalized . '/podcast')));
    $lettersUrl = (string) ($context['letterIndexUrlValue'] ?? $context['lettersIndexUrl'] ?? $context['letters_url'] ?? ($GLOBALS['lettersIndexUrl'] ?? ($baseNormalized === '/' ? '/letras' : $baseNormalized . '/letras')));
    $newslettersUrl = (string) ($context['newslettersIndexUrl'] ?? $context['newsletters_url'] ?? ($GLOBALS['newslettersIndexUrl'] ?? ($baseNormalized === '/' ? '/newsletters' : $baseNormalized . '/newsletters')));
    $actualityUrl = (string) ($context['actualityUrl'] ?? $context['actuality_url'] ?? (($baseNormalized === '/' ? '' : $baseNormalized) . nammu_fediverse_profile_alias_path($config, $baseNormalized === '/' ? '' : $baseNormalized)));
    $avisosUrl = (string) ($context['avisosUrl'] ?? $context['avisos_url'] ?? ($baseNormalized === '/' ? '/avisos' : $baseNormalized . '/avisos'));
    $postalUrl = (string) ($context['postalUrl'] ?? $context['postal_url'] ?? '/correos');
    $postalSvg = (string) ($context['postalLogoSvg'] ?? $context['postal_svg'] ?? '');

    $socialRssConfig = is_array($config['social_rss'] ?? null) ? $config['social_rss'] : [];
    $subscriptionConfig = is_array($theme['subscription'] ?? null) ? $theme['subscription'] : [];

    $showLetters = array_key_exists('showLetterButton', $context)
        ? !empty($context['showLetterButton'])
        : (array_key_exists('show_letters', $context) ? !empty($context['show_letters']) : false);
    $hasActuality = array_key_exists('hasActuality', $context)
        ? !empty($context['hasActuality'])
        : (array_key_exists('has_actuality', $context) ? !empty($context['has_actuality']) : (function_exists('nammu_actuality_has_content') ? nammu_actuality_has_content($config) : (trim((string) ($socialRssConfig['feeds'] ?? '')) !== '')));

    return nammu_render_header_buttons([
        'accent' => $colors['accent'] ?? '#0a4c8a',
        'home_url' => $homeUrl,
        'search_url' => $searchUrl,
        'categories_url' => $categoriesUrl,
        'itineraries_url' => $itinerariesUrl,
        'podcast_url' => $podcastUrl,
        'letters_url' => $lettersUrl,
        'show_letters' => $showLetters,
        'actuality_url' => $actualityUrl,
        'has_actuality' => $hasActuality,
        'newsletters_url' => $newslettersUrl,
        'avisos_url' => $avisosUrl,
        'postal_url' => $postalUrl,
        'postal_svg' => $postalSvg,
        'has_categories' => !empty($context['hasCategories'] ?? $context['has_categories'] ?? false),
        'has_itineraries' => !empty($context['hasItineraries'] ?? $context['has_itineraries'] ?? false),
        'has_podcast' => !empty($context['hasPodcast'] ?? $context['has_podcast'] ?? false),
        'has_newsletters' => !empty($context['hasNewsletters'] ?? $context['has_newsletters'] ?? ($GLOBALS['hasNewsletters'] ?? false)),
        'subscription_enabled' => !empty($context['subscriptionEnabled'] ?? $context['subscription_enabled'] ?? (($subscriptionConfig['mode'] ?? 'none') !== 'none')),
        'postal_enabled' => !empty($context['postalEnabled'] ?? $context['postal_enabled'] ?? false),
    ]);
}

function nammu_public_subscription_menu_label(bool $hasNewsletters): string
{
    return $hasNewsletters ? 'Suscripción a Avisos y Newsletter' : 'Suscripción a Avisos';
}

function nammu_newsletter_access_file(): string
{
    return __DIR__ . '/../config/newsletters-access.json';
}

function nammu_newsletter_load_access_entries(): array
{
    $file = nammu_newsletter_access_file();
    if (!is_file($file)) {
        return [];
    }
    $raw = file_get_contents($file);
    if ($raw === false || $raw === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function nammu_newsletter_save_access_entries(array $entries): void
{
    $file = nammu_newsletter_access_file();
    nammu_ensure_directory(dirname($file));
    $payload = json_encode(array_values($entries), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if ($payload === false) {
        return;
    }
    nammu_atomic_write_file($file, $payload);
}

function nammu_newsletter_purge_access_entries(array $entries): array
{
    $now = time();
    $filtered = [];
    foreach ($entries as $entry) {
        if (!is_array($entry)) {
            continue;
        }
        $expires = (int) ($entry['expires_at'] ?? 0);
        if ($expires > $now) {
            $filtered[] = $entry;
        }
    }
    return $filtered;
}

function nammu_newsletter_issue_access_token(string $email, int $ttlSeconds = 3600): array
{
    $token = bin2hex(random_bytes(16));
    $expires = time() + $ttlSeconds;
    $entries = nammu_newsletter_load_access_entries();
    $entries = nammu_newsletter_purge_access_entries($entries);
    $entries[] = [
        'email' => strtolower(trim($email)),
        'token' => $token,
        'expires_at' => $expires,
    ];
    nammu_newsletter_save_access_entries($entries);
    return ['token' => $token, 'expires_at' => $expires];
}

function nammu_newsletter_validate_access(string $email, string $token): bool
{
    return is_array(nammu_newsletter_validate_access_entry($email, $token));
}

function nammu_newsletter_validate_access_entry(string $email, string $token): ?array
{
    $email = strtolower(trim($email));
    if ($email === '' || $token === '') {
        return null;
    }
    $now = time();
    $entries = nammu_newsletter_load_access_entries();
    $entries = nammu_newsletter_purge_access_entries($entries);
    $validEntry = null;
    foreach ($entries as $entry) {
        if (!is_array($entry)) {
            continue;
        }
        $expires = (int) ($entry['expires_at'] ?? 0);
        if ($expires <= $now) {
            continue;
        }
        if (($entry['email'] ?? '') === $email && ($entry['token'] ?? '') === $token) {
            $validEntry = [
                'email' => $email,
                'token' => $token,
                'expires_at' => $expires,
            ];
            break;
        }
    }
    if (count($entries) !== count(nammu_newsletter_load_access_entries())) {
        nammu_newsletter_save_access_entries($entries);
    }
    return $validEntry;
}


function nammu_contact_settings_from_config(array $config): array
{
    $contact = is_array($config['contact'] ?? null) ? $config['contact'] : [];
    $telegram = trim((string) ($contact['telegram'] ?? ''));
    $email = trim((string) ($contact['email'] ?? ''));
    $phone = trim((string) ($contact['phone'] ?? ''));
    $footer = ($contact['footer'] ?? 'off') === 'on';
    $signature = ($contact['signature'] ?? 'off') === 'on';
    $fields = $contact['signature_fields'] ?? [];
    if (!is_array($fields)) {
        $fields = [];
    }
    $fields = array_values(array_intersect(['telegram', 'email', 'phone'], $fields));
    return [
        'telegram' => $telegram,
        'email' => $email,
        'phone' => $phone,
        'footer' => $footer,
        'signature' => $signature,
        'signature_fields' => $fields,
    ];
}

function nammu_contact_settings(): array
{
    return nammu_contact_settings_from_config(nammu_load_config());
}

function nammu_contact_signature_lines(array $contact): array
{
    $fields = $contact['signature_fields'] ?? [];
    if (!is_array($fields)) {
        $fields = [];
    }
    $lines = [];
    foreach ($fields as $field) {
        if ($field === 'telegram') {
            $handle = trim((string) ($contact['telegram'] ?? ''));
            if ($handle !== '') {
                $handle = ltrim($handle, '@');
                $lines[] = '@' . $handle;
            }
        } elseif ($field === 'email') {
            $email = trim((string) ($contact['email'] ?? ''));
            if ($email !== '') {
                $lines[] = $email;
            }
        } elseif ($field === 'phone') {
            $phone = trim((string) ($contact['phone'] ?? ''));
            if ($phone !== '') {
                $lines[] = $phone;
            }
        }
    }
    return $lines;
}

function nammu_contact_signature_items(array $contact): array
{
    $fields = $contact['signature_fields'] ?? [];
    if (!is_array($fields)) {
        $fields = [];
    }
    $items = [];
    foreach ($fields as $field) {
        if ($field === 'telegram') {
            $handle = trim((string) ($contact['telegram'] ?? ''));
            if ($handle !== '') {
                $handle = ltrim($handle, '@');
                $items[] = [
                    'label' => '@' . $handle,
                    'href' => 'https://t.me/' . rawurlencode($handle),
                ];
            }
        } elseif ($field === 'email') {
            $email = trim((string) ($contact['email'] ?? ''));
            if ($email !== '') {
                $items[] = [
                    'label' => $email,
                    'href' => 'mailto:' . $email,
                ];
            }
        } elseif ($field === 'phone') {
            $phone = trim((string) ($contact['phone'] ?? ''));
            if ($phone !== '') {
                $tel = preg_replace('/\s+/', '', $phone);
                $items[] = [
                    'label' => $phone,
                    'href' => 'tel:' . $tel,
                ];
            }
        }
    }
    return $items;
}

function nammu_contact_footer_items(array $contact): array
{
    $items = [];
    $telegram = trim((string) ($contact['telegram'] ?? ''));
    if ($telegram !== '') {
        $handle = ltrim($telegram, '@');
        $url = preg_match('#^https?://#i', $telegram) ? $telegram : ('https://t.me/' . rawurlencode($handle));
        $items[] = [
            'label' => '@' . $handle,
            'href' => $url,
            'svg' => '<svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" xmlns="http://www.w3.org/2000/svg"><path fill="currentColor" d="M21.7 5.2a1 1 0 0 0-1.1-.1L3.5 12.1a1 1 0 0 0 .1 1.9l4.7 1.7 1.9 5.1a1 1 0 0 0 1.7.3l2.8-3.2 4.6 3.4a1 1 0 0 0 1.6-.6l2-12.4a1 1 0 0 0-.2-0.7zM9.5 14.8l8-6.4-6.2 7.6-.2 2.8-1.2-3.1-3.5-1.3 11.7-4.6-10.6 5z"/></svg>',
        ];
    }
    $email = trim((string) ($contact['email'] ?? ''));
    if ($email !== '') {
        $items[] = [
            'label' => $email,
            'href' => 'mailto:' . $email,
            'svg' => '<svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" xmlns="http://www.w3.org/2000/svg"><rect x="3" y="5" width="18" height="14" rx="2" fill="none" stroke="currentColor" stroke-width="2"/><polyline points="3,7 12,13 21,7" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        ];
    }
    $phone = trim((string) ($contact['phone'] ?? ''));
    if ($phone !== '') {
        $tel = preg_replace('/\s+/', '', $phone);
        $items[] = [
            'label' => $phone,
            'href' => 'tel:' . $tel,
            'svg' => '<svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" xmlns="http://www.w3.org/2000/svg"><path fill="currentColor" d="M6.62 10.79a15.05 15.05 0 0 0 6.59 6.59l2.2-2.2a1 1 0 0 1 .97-.25c1.07.27 2.22.41 3.41.41a1 1 0 0 1 1 1V20a1 1 0 0 1-1 1C10.4 21 3 13.6 3 4a1 1 0 0 1 1-1h3.5a1 1 0 0 1 1 1c0 1.19.14 2.34.41 3.41a1 1 0 0 1-.25.97l-2.04 2.41z"/></svg>',
        ];
    }
    return $items;
}

/*
 * Acceso al archivo de newsletters sin cookie. El enlace del email valida el token de un solo uso del almacén
 * (newsletters-access.json, caduca en una hora) y a partir de ahí el acceso viaja como un portador firmado con
 * HMAC en el parámetro ?acceso= de los enlaces del archivo; el navegador lo guarda en localStorage para volver
 * mientras dure la validez. El servidor sigue comprobando cada vez el token contra el almacén.
 */
function nammu_newsletter_access_param(): string
{
    return 'acceso';
}

function nammu_newsletter_access_carrier(string $email, string $token): string
{
    $payload = json_encode(['e' => strtolower(trim($email)), 't' => trim($token)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($payload)) {
        return '';
    }
    $encoded = nammu_base64url_encode($payload);
    return $encoded . '.' . nammu_base64url_encode(hash_hmac('sha256', 'newsletter-access|' . $encoded, nammu_mailing_secret(), true));
}

function nammu_newsletter_access_from_carrier(?string $carrier): ?array
{
    $carrier = trim((string) $carrier);
    if ($carrier === '' || strlen($carrier) > 2048 || substr_count($carrier, '.') !== 1) {
        return null;
    }
    [$encoded, $signature] = explode('.', $carrier, 2);
    $expected = nammu_base64url_encode(hash_hmac('sha256', 'newsletter-access|' . $encoded, nammu_mailing_secret(), true));
    if ($encoded === '' || !hash_equals($expected, $signature)) {
        return null;
    }
    $data = json_decode(nammu_base64url_decode($encoded), true);
    $email = is_array($data) ? strtolower(trim((string) ($data['e'] ?? ''))) : '';
    $token = is_array($data) ? trim((string) ($data['t'] ?? '')) : '';
    if ($email === '' || $token === '') {
        return null;
    }
    return ['email' => $email, 'token' => $token];
}

function nammu_newsletter_request_access_carrier(): string
{
    $param = nammu_newsletter_access_param();
    $value = $_POST[$param] ?? ($_GET[$param] ?? '');
    return is_string($value) ? trim($value) : '';
}

/** Acceso al archivo que viaja en la petición actual (parámetro ?acceso=), ya verificado en firma. */
function nammu_newsletter_request_access(): ?array
{
    return nammu_newsletter_access_from_carrier(nammu_newsletter_request_access_carrier());
}

function nammu_newsletter_url_with_access(string $url, string $carrier): string
{
    $carrier = trim($carrier);
    if ($carrier === '' || $url === '') {
        return $url;
    }
    return $url . (str_contains($url, '?') ? '&' : '?') . nammu_newsletter_access_param() . '=' . rawurlencode($carrier);
}

/**
 * JS que acompaña al archivo de newsletters: guarda el portador en localStorage, limpia la barra de direcciones y,
 * en la pantalla de acceso, reintenta con el portador guardado (o lo olvida si ya no vale).
 */
function nammu_newsletter_access_script(bool $granted, string $carrier = ''): string
{
    $param = json_encode(nammu_newsletter_access_param(), JSON_UNESCAPED_SLASHES);
    $carrierJson = json_encode($carrier, JSON_UNESCAPED_SLASHES);
    $grantedJson = $granted ? 'true' : 'false';
    return <<<HTML
<script>
(function() {
    var key = 'nammu_newsletter_access';
    var param = {$param};
    var granted = {$grantedJson};
    var carrier = {$carrierJson};
    var url;
    try { url = new URL(window.location.href); } catch (e) { return; }
    var inUrl = url.searchParams.get(param) || '';
    if (granted) {
        try { if (carrier) { window.localStorage.setItem(key, carrier); } } catch (e) {}
        if (inUrl) {
            url.searchParams.delete(param);
            window.history.replaceState(null, '', url.toString());
        }
        return;
    }
    var stored = '';
    try { stored = window.localStorage.getItem(key) || ''; } catch (e) {}
    if (inUrl) {
        // El servidor no ha aceptado el portador de la URL: si es el guardado, ya no vale.
        try { if (stored === inUrl) { window.localStorage.removeItem(key); } } catch (e) {}
        return;
    }
    if (stored) {
        url.searchParams.set(param, stored);
        window.location.replace(url.toString());
    }
})();
</script>
HTML;
}

function nammu_mailing_default_prefs(): array
{
    return [
        'posts' => true,
        'itineraries' => true,
        'podcast' => true,
        'newsletter' => true,
    ];
}

function nammu_mailing_normalize_entry($entry): ?array
{
    if (is_string($entry)) {
        $email = strtolower(trim($entry));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }
        return [
            'email' => $email,
            'prefs' => nammu_mailing_default_prefs(),
            'newsletter_since' => null,
        ];
    }
    if (!is_array($entry)) {
        return null;
    }
    $email = strtolower(trim((string) ($entry['email'] ?? '')));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return null;
    }
    $prefsRaw = $entry['prefs'] ?? [];
    $prefs = nammu_mailing_default_prefs();
    if (is_array($prefsRaw)) {
        foreach ($prefs as $key => $default) {
            $value = $prefsRaw[$key] ?? $default;
            if (is_string($value)) {
                $value = strtolower($value) !== 'off' && $value !== '0' && $value !== '';
            } else {
                $value = (bool) $value;
            }
            $prefs[$key] = $value;
        }
    }
    $newsletterSince = null;
    if (array_key_exists('newsletter_since', $entry)) {
        $rawSince = $entry['newsletter_since'];
        if (is_numeric($rawSince)) {
            $newsletterSince = (int) $rawSince;
        } elseif (is_string($rawSince) && trim($rawSince) !== '') {
            $parsed = strtotime($rawSince);
            if ($parsed !== false) {
                $newsletterSince = (int) $parsed;
            }
        }
    }
    return [
        'email' => $email,
        'prefs' => $prefs,
        'newsletter_since' => $newsletterSince,
    ];
}

function nammu_is_newsletter_subscriber(string $email): bool
{
    $email = strtolower(trim($email));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $file = __DIR__ . '/../config/mailing-subscribers.json';
    if (!is_file($file)) {
        return false;
    }
    $raw = file_get_contents($file);
    if ($raw === false || $raw === '') {
        return false;
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return false;
    }
    foreach ($decoded as $entry) {
        $normalized = nammu_mailing_normalize_entry($entry);
        if ($normalized === null) {
            continue;
        }
        if (($normalized['email'] ?? '') === $email && !empty(($normalized['prefs'] ?? [])['newsletter'])) {
            return true;
        }
    }
    return false;
}

function nammu_get_newsletter_since(string $email): ?int
{
    $email = strtolower(trim($email));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return null;
    }
    $file = __DIR__ . '/../config/mailing-subscribers.json';
    if (!is_file($file)) {
        return null;
    }
    $raw = file_get_contents($file);
    if ($raw === false || $raw === '') {
        return null;
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return null;
    }
    foreach ($decoded as $entry) {
        $normalized = nammu_mailing_normalize_entry($entry);
        if ($normalized === null) {
            continue;
        }
        if (($normalized['email'] ?? '') === $email && !empty(($normalized['prefs'] ?? [])['newsletter'])) {
            $since = $normalized['newsletter_since'] ?? null;
            return is_int($since) && $since > 0 ? $since : null;
        }
    }
    return null;
}

function nammu_newsletter_collect_items(string $contentDir, string $baseUrl = ''): array
{
    $items = [];
    $files = glob(rtrim($contentDir, '/') . '/*.md') ?: [];
    foreach ($files as $file) {
        $raw = @file_get_contents($file);
        if ($raw === false) {
            continue;
        }
        if (!preg_match('/^---\\s*\\R(.*?)\\R---\\s*\\R?(.*)$/s', $raw, $matches)) {
            continue;
        }
        $metaRaw = $matches[1];
        $content = $matches[2] ?? '';
        $metadata = [];
        foreach (preg_split('/\\R/', $metaRaw) as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, ':')) {
                continue;
            }
            [$key, $value] = explode(':', $line, 2);
            $metadata[trim($key)] = trim($value);
        }
        $template = strtolower(trim((string) ($metadata['Template'] ?? '')));
        if ($template !== 'newsletter') {
            continue;
        }
        $status = strtolower(trim((string) ($metadata['Status'] ?? '')));
        if ($status !== 'newsletter') {
            continue;
        }
        $dateValue = trim((string) ($metadata['Date'] ?? ''));
        $timestamp = $dateValue !== '' ? strtotime($dateValue) : false;
        if ($timestamp === false) {
            $timestamp = @filemtime($file) ?: time();
        }
        $image = nammu_resolve_asset((string) ($metadata['Image'] ?? ''), $baseUrl);
        $items[] = [
            'slug' => basename($file, '.md'),
            'title' => (string) ($metadata['Title'] ?? ''),
            'description' => (string) ($metadata['Description'] ?? ''),
            'image' => $image,
            'date' => $dateValue,
            'timestamp' => $timestamp,
            'content' => $content,
        ];
    }
    usort($items, static function (array $a, array $b): int {
        return ($b['timestamp'] ?? 0) <=> ($a['timestamp'] ?? 0);
    });
    return $items;
}

function nammu_parse_hex_color(string $hex, int &$r, int &$g, int &$b): bool
{
    $value = ltrim(trim($hex), '#');
    if (strlen($value) === 3) {
        $value = $value[0] . $value[0] . $value[1] . $value[1] . $value[2] . $value[2];
    }
    if (strlen($value) !== 6 || !ctype_xdigit($value)) {
        return false;
    }
    $r = hexdec(substr($value, 0, 2));
    $g = hexdec(substr($value, 2, 2));
    $b = hexdec(substr($value, 4, 2));
    return true;
}

function nammu_pick_contrast_color(string $backgroundHex, string $light = '#ffffff', string $dark = '#111111'): string
{
    $r = $g = $b = 0;
    if (!nammu_parse_hex_color($backgroundHex, $r, $g, $b)) {
        return $dark;
    }
    $yiq = (($r * 299) + ($g * 587) + ($b * 114)) / 1000;
    return $yiq >= 160 ? $dark : $light;
}

function nammu_newsletter_expand_image_urls(string $html, string $baseUrl): string
{
    if ($html === '' || $baseUrl === '') {
        return $html;
    }
    $baseUrl = rtrim($baseUrl, '/');
    $singleAttrCallback = static function (array $matches) use ($baseUrl): string {
        $prefix = $matches[1] ?? '';
        $quote = $matches[2] ?? '"';
        $value = $matches[3] ?? '';
        $suffix = $matches[4] ?? '';
        $normalized = trim($value);
        if ($normalized === '' || preg_match('#^(https?:)?//#i', $normalized) || str_starts_with($normalized, 'data:') || str_starts_with($normalized, 'mailto:') || str_starts_with($normalized, 'tel:')) {
            return $matches[0];
        }
        $normalized = ltrim($normalized, '/');
        return $prefix . $quote . $baseUrl . '/' . $normalized . $quote . $suffix;
    };
    $srcsetCallback = static function (array $matches) use ($baseUrl): string {
        $prefix = $matches[1] ?? '';
        $quote = $matches[2] ?? '"';
        $value = $matches[3] ?? '';
        $suffix = $matches[4] ?? '';
        $parts = array_filter(array_map('trim', explode(',', $value)));
        if (empty($parts)) {
            return $matches[0];
        }
        $rebuilt = [];
        foreach ($parts as $part) {
            $segments = preg_split('/\\s+/', $part, 2);
            $urlPart = $segments[0] ?? '';
            $descriptor = $segments[1] ?? '';
            $normalized = trim($urlPart);
            if ($normalized !== '' && !preg_match('#^(https?:)?//#i', $normalized) && !str_starts_with($normalized, 'data:')) {
                $normalized = ltrim($normalized, '/');
                $normalized = $baseUrl . '/' . $normalized;
            }
            $rebuilt[] = trim($normalized . ($descriptor !== '' ? ' ' . $descriptor : ''));
        }
        return $prefix . $quote . implode(', ', $rebuilt) . $quote . $suffix;
    };
    $html = preg_replace_callback('/(<img\\b[^>]*\\bsrc\\s*=\\s*)([\"\'])([^\"\']+)(\\2[^>]*>)/i', $singleAttrCallback, $html) ?? $html;
    $html = preg_replace_callback('/(<a\\b[^>]*\\bhref\\s*=\\s*)([\"\'])([^\"\']+)(\\2[^>]*>)/i', $singleAttrCallback, $html) ?? $html;
    $html = preg_replace_callback('/(<img\\b[^>]*\\bsrcset\\s*=\\s*)([\"\'])([^\"\']+)(\\2[^>]*>)/i', $srcsetCallback, $html) ?? $html;
    $html = preg_replace_callback('/(<source\\b[^>]*\\bsrc\\s*=\\s*)([\"\'])([^\"\']+)(\\2[^>]*>)/i', $singleAttrCallback, $html) ?? $html;
    $html = preg_replace_callback('/(<source\\b[^>]*\\bsrcset\\s*=\\s*)([\"\'])([^\"\']+)(\\2[^>]*>)/i', $srcsetCallback, $html) ?? $html;
    $html = preg_replace_callback('/(<video\\b[^>]*\\bposter\\s*=\\s*)([\"\'])([^\"\']+)(\\2[^>]*>)/i', $singleAttrCallback, $html) ?? $html;
    $html = preg_replace_callback('/(<audio\\b[^>]*\\bsrc\\s*=\\s*)([\"\'])([^\"\']+)(\\2[^>]*>)/i', $singleAttrCallback, $html) ?? $html;
    $html = preg_replace_callback('/(<video\\b[^>]*\\bsrc\\s*=\\s*)([\"\'])([^\"\']+)(\\2[^>]*>)/i', $singleAttrCallback, $html) ?? $html;
    return $html;
}

function nammu_mailing_secret(): string
{
    $file = __DIR__ . '/../config/mailing-secret.key';
    if (!is_file($file)) {
        nammu_ensure_directory(dirname($file));
        $secret = bin2hex(random_bytes(32));
        nammu_atomic_write_file($file, $secret);
        nammu_apply_shared_permissions($file, 0640, dirname($file));
        return $secret;
    }
    $secret = trim((string) file_get_contents($file));
    if ($secret === '') {
        $secret = bin2hex(random_bytes(32));
        nammu_atomic_write_file($file, $secret);
        nammu_apply_shared_permissions($file, 0640, dirname($file));
    }
    return $secret;
}

function nammu_mailing_unsubscribe_token(string $email): string
{
    $secret = nammu_mailing_secret();
    return hash_hmac('sha256', strtolower(trim($email)), $secret);
}

function nammu_public_subscription_form_token(int $issuedAt, string $context = 'subscribe'): string
{
    $issuedAt = max(0, $issuedAt);
    $context = trim($context);
    if ($context === '') {
        $context = 'subscribe';
    }
    return hash_hmac('sha256', $context . '|' . $issuedAt, nammu_mailing_secret());
}

function nammu_public_subscription_form_is_valid($token, $issuedAt, string $context = 'subscribe', int $minAge = 3, int $maxAge = 7200): bool
{
    $issuedAt = (int) $issuedAt;
    $token = trim((string) $token);
    if ($issuedAt <= 0 || $token === '') {
        return false;
    }
    $now = time();
    $age = $now - $issuedAt;
    if ($age < max(0, $minAge) || $age > max($minAge, $maxAge)) {
        return false;
    }
    $expected = nammu_public_subscription_form_token($issuedAt, $context);
    if (!hash_equals($expected, $token)) {
        return false;
    }
    // Prueba de trabajo que calcula el navegador (ver nammu_public_subscription_hidden_fields_html): los robots que
    // envían el formulario sin ejecutar JavaScript no la traen y se descartan en silencio, como con el campo trampa.
    return nammu_public_subscription_proof_is_valid($token, $_POST['subscription_proof'] ?? '');
}

/** Bits a cero que debe tener sha256(token:prueba). 12 bits son unas 4.000 pruebas: décimas de segundo en un navegador. */
const NAMMU_SUBSCRIPTION_PROOF_BITS = 12;

function nammu_public_subscription_proof_is_valid(string $token, $proof): bool
{
    $proof = is_string($proof) ? trim($proof) : '';
    if ($token === '' || $proof === '' || strlen($proof) > 20 || !ctype_digit($proof)) {
        return false;
    }
    $hash = hash('sha256', $token . ':' . $proof);
    $hexChars = intdiv(NAMMU_SUBSCRIPTION_PROOF_BITS, 4);
    return strncmp($hash, str_repeat('0', $hexChars), $hexChars) === 0;
}

function nammu_public_subscription_hidden_fields_html(string $context = 'subscribe'): string
{
    $issuedAt = time();
    $token = nammu_public_subscription_form_token($issuedAt, $context);
    $prefix = str_repeat('0', intdiv(NAMMU_SUBSCRIPTION_PROOF_BITS, 4));
    // El navegador calcula la prueba cuando la persona toca el formulario (o al enviarlo, si aún no la tiene).
    $script = '<script>(function(){var s=document.currentScript,f=s&&s.closest?s.closest("form"):null;if(!f||!window.crypto||!crypto.subtle||!window.TextEncoder)return;'
        . 'var t=f.querySelector("input[name=subscription_token]"),p=f.querySelector("input[name=subscription_proof]"),w=null;if(!t||!p)return;'
        . 'function hx(b){var a=new Uint8Array(b),o="";for(var i=0;i<a.length;i++)o+=(a[i]<16?"0":"")+a[i].toString(16);return o}'
        . 'function go(){if(w)return w;w=(async function(){var e=new TextEncoder(),n=0;while(true){var h=hx(await crypto.subtle.digest("SHA-256",e.encode(t.value+":"+n)));'
        . 'if(h.indexOf("' . $prefix . '")===0){p.value=String(n);return}n++}})();return w}'
        . '["focusin","pointerdown","keydown","touchstart"].forEach(function(ev){f.addEventListener(ev,go,{passive:true})});'
        . 'f.addEventListener("submit",function(ev){if(p.value!=="")return;ev.preventDefault();go().then(function(){HTMLFormElement.prototype.submit.call(f)})})})();</script>'
        . '<noscript><small>Para suscribirte hace falta tener JavaScript activado.</small></noscript>';
    return '<input type="hidden" name="subscription_issued_at" value="' . htmlspecialchars((string) $issuedAt, ENT_QUOTES, 'UTF-8') . '">' .
        '<input type="hidden" name="subscription_token" value="' . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '">' .
        '<input type="hidden" name="subscription_proof" value="">' . $script;
}

function nammu_mailing_unsubscribe_link(string $email): string
{
    $token = nammu_mailing_unsubscribe_token($email);
    $base = nammu_base_url();
    $base = $base !== '' ? rtrim($base, '/') : '';
    return $base . '/unsubscribe.php?email=' . urlencode($email) . '&token=' . urlencode($token);
}

function nammu_load_mailing_tokens(): array
{
    $file = __DIR__ . '/../config/mailing-tokens.json';
    if (!is_file($file)) {
        return [];
    }
    $raw = file_get_contents($file);
    if ($raw === false || $raw === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function nammu_google_refresh_access_token(string $clientId, string $clientSecret, string $refreshToken): array
{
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
    $context = stream_context_create($opts);
    $raw = @file_get_contents('https://oauth2.googleapis.com/token', false, $context);
    if ($raw === false) {
        throw new RuntimeException('No se pudo refrescar el token con Google.');
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        throw new RuntimeException('Respuesta inesperada al refrescar token.');
    }
    if (isset($decoded['error'])) {
        $message = is_string($decoded['error']) ? $decoded['error'] : 'Error de OAuth';
        $desc = isset($decoded['error_description']) ? ' (' . $decoded['error_description'] . ')' : '';
        throw new RuntimeException($message . $desc);
    }
    return $decoded;
}

function nammu_gmail_send_message(string $from, string $to, string $subject, string $textBody, string $htmlBody, string $accessToken, ?string $fromName = null): array
{
    $boundary = '=_NammuMailer_' . bin2hex(random_bytes(8));
    $displayName = $fromName && trim($fromName) !== '' ? trim($fromName) : '';
    $displayName = str_replace(['"', "\r", "\n"], '', $displayName);
    $encodedName = $displayName !== '' && function_exists('mb_encode_mimeheader')
        ? mb_encode_mimeheader($displayName, 'UTF-8', 'Q', "\r\n")
        : ($displayName !== '' ? '=?UTF-8?B?' . base64_encode($displayName) . '?=' : '');
    $fromHeader = $encodedName !== '' ? $encodedName . ' <' . $from . '>' : $from;
    $subjectHeader = function_exists('mb_encode_mimeheader')
        ? mb_encode_mimeheader($subject, 'UTF-8', 'Q', "\r\n")
        : '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $headers = [
        'From: ' . $fromHeader,
        'Reply-To: ' . $fromHeader,
        'To: ' . $to,
        'Subject: ' . $subjectHeader,
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
    ];
    $body = [];
    $body[] = '--' . $boundary;
    $body[] = 'Content-Type: text/plain; charset=UTF-8';
    $body[] = 'Content-Transfer-Encoding: 7bit';
    $body[] = '';
    $body[] = $textBody;
    $body[] = '--' . $boundary;
    $body[] = 'Content-Type: text/html; charset=UTF-8';
    $body[] = 'Content-Transfer-Encoding: 7bit';
    $body[] = '';
    $body[] = $htmlBody;
    $body[] = '--' . $boundary . '--';
    $rawMessage = implode("\r\n", array_merge($headers, [''], $body));
    $payload = json_encode(['raw' => rtrim(strtr(base64_encode($rawMessage), '+/', '-_'), '=')]);
    if ($payload === false) {
        throw new RuntimeException('No se pudo preparar el mensaje.');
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
    $context = stream_context_create($opts);
    $response = @file_get_contents('https://gmail.googleapis.com/gmail/v1/users/me/messages/send', false, $context);
    if ($response === false) {
        $responseHeaders = function_exists('http_get_last_response_headers') ? http_get_last_response_headers() : null;
        $status = is_array($responseHeaders) && isset($responseHeaders[0]) ? (string) $responseHeaders[0] : 'sin respuesta';
        return [false, 'HTTP ' . $status];
    }
    $decoded = json_decode($response, true);
    if (!is_array($decoded) || !isset($decoded['id'])) {
        if (isset($decoded['error']['message'])) {
            return [false, 'Error Gmail: ' . $decoded['error']['message']];
        }
        return [false, 'Respuesta inesperada al enviar correo'];
    }
    return [true, null];
}

function nammu_send_newsletter_access_email(array $settings, string $email, string $token, string $nextPath = ''): void
{
    $mailing = $settings['mailing'] ?? [];
    $clientId = $mailing['client_id'] ?? '';
    $clientSecret = $mailing['client_secret'] ?? '';
    $fromEmail = $mailing['gmail_address'] ?? '';
    $tokens = nammu_load_mailing_tokens();
    $refresh = $tokens['refresh_token'] ?? '';
    $siteLabel = trim((string) ($settings['site_name'] ?? 'tu blog'));
    $authorName = trim((string) ($settings['site_author'] ?? ''));
    $base = nammu_base_url();
    $base = $base !== '' ? rtrim($base, '/') : '';
    $link = $base . '/newsletters?email=' . urlencode($email) . '&token=' . urlencode($token);
    if ($nextPath !== '') {
        $link .= '&next=' . urlencode($nextPath);
    }
    $subject = 'Acceso al archivo de newsletters de ' . $siteLabel;
    $textBody = "Confirma tu acceso al archivo de newsletters de {$siteLabel} haciendo clic en el enlace:\n{$link}\n\nSólo podrás leer los newsletters enviados después de haberte suscrito.\n\nEste enlace caduca en 1 hora.";
    $htmlBody = '<p>Confirma tu acceso al archivo de newsletters de ' . htmlspecialchars($siteLabel, ENT_QUOTES, 'UTF-8') . ':</p><p><a href="' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '">Acceder al archivo</a></p><p>Sólo podrás leer los newsletters enviados después de haberte suscrito.</p><p>Este enlace caduca en 1 hora.</p>';
    if ($clientId !== '' && $clientSecret !== '' && $fromEmail !== '' && $refresh !== '') {
        $refreshed = nammu_google_refresh_access_token($clientId, $clientSecret, $refresh);
        $accessToken = $refreshed['access_token'] ?? '';
        if ($accessToken !== '') {
            $fromName = $authorName !== '' ? $authorName : $siteLabel;
            nammu_gmail_send_message($fromEmail, $email, $subject, $textBody, $htmlBody, $accessToken, $fromName);
            return;
        }
    }
    $headers = [];
    $fromName = $authorName !== '' ? $authorName : ($siteLabel !== '' ? $siteLabel : 'Nammu');
    $encodedName = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
    $headers[] = 'From: ' . $encodedName . ' <no-reply@' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '>';
    $headers[] = 'Content-Type: text/plain; charset=UTF-8';
    @mail($email, $subject, $textBody, implode("\r\n", $headers));
}

function nammu_build_newsletter_html(array $settings, string $title, string $contentHtml, string $imagePath, string $recipientEmail): string
{
    $mailingConfig = $settings['mailing'] ?? [];
    $blogName = $settings['site_name'] ?? 'Tu blog';
    $authorName = $settings['site_author'] ?? 'Autor';
    $siteBase = rtrim($settings['site_url'] ?? '', '/');
    $baseForAssets = $siteBase !== '' ? $siteBase : rtrim(nammu_base_url(), '/');
    $link = $siteBase !== '' ? $siteBase : rtrim(nammu_base_url(), '/');
    $imageUrl = '';
    if ($imagePath !== '') {
        if (preg_match('#^https?://#i', $imagePath)) {
            $imageUrl = $imagePath;
        } else {
            $normalizedImage = ltrim($imagePath, '/');
            $normalizedImage = str_replace(['../', '..\\', './', '.\\'], '', $normalizedImage);
            $candidates = [];
            $candidates[] = $normalizedImage;
            if (!str_starts_with($normalizedImage, 'assets/')) {
                $candidates[] = 'assets/' . $normalizedImage;
            }
            foreach ($candidates as $cand) {
                $local = dirname(__DIR__) . '/' . $cand;
                if (is_file($local) || is_file(dirname(__DIR__) . '/' . ltrim($cand, '/'))) {
                    $imageUrl = $baseForAssets . '/' . $cand;
                    break;
                }
            }
            if ($imageUrl === '' && !empty($candidates)) {
                $imageUrl = $baseForAssets . '/' . $candidates[0];
            }
        }
    }
    $logoPath = $settings['template']['images']['logo'] ?? '';
    $logoUrl = '';
    if ($logoPath !== '') {
        if (preg_match('#^https?://#i', $logoPath)) {
            $logoUrl = $logoPath;
        } else {
            $normalizedLogo = ltrim($logoPath, '/');
            $normalizedLogo = str_replace(['../', '..\\', './', '.\\'], '', $normalizedLogo);
            $logoUrl = $baseForAssets . '/' . $normalizedLogo;
        }
    }
    $colors = $settings['template']['colors'] ?? [];
    $colorBackground = $colors['background'] ?? '#ffffff';
    $colorText = $colors['text'] ?? '#222222';
    $colorHighlight = $colors['highlight'] ?? '#f3f6f9';
    $colorAccent = $colors['accent'] ?? '#0a4c8a';
    $colorH2 = $colors['h2'] ?? $colorText;
    $headerBg = $colors['h1'] ?? $colorAccent;
    $ctaColor = $colors['h1'] ?? $colorAccent;
    $signatureColor = $colors['h1'] ?? $colorAccent;
    $outerBg = $colorHighlight;
    $cardBg = $colorBackground;
    $footerBg = $colorHighlight;
    $border = $colorAccent;
    $headerText = nammu_pick_contrast_color($headerBg, '#ffffff', '#111111');
    $ctaText = nammu_pick_contrast_color($ctaColor, '#ffffff', '#111111');
    $footerText = nammu_pick_contrast_color($footerBg, '#ffffff', $colorText);
    $titleFont = $settings['template']['fonts']['title'] ?? 'Arial';
    $bodyFont = $settings['template']['fonts']['body'] ?? 'Arial';
    $fontsUrl = '';
    $fontFamilies = [];
    foreach ([$titleFont, $bodyFont] as $fontCandidate) {
        $clean = trim((string) $fontCandidate);
        if ($clean !== '') {
            $fontFamilies[] = str_replace(' ', '+', $clean) . ':wght@400;600;700';
        }
    }
    if (!empty($fontFamilies)) {
        $fontsUrl = 'https://fonts.googleapis.com/css2?family=' . implode('&family=', array_unique($fontFamilies)) . '&display=swap';
    }
    $titleFontCss = htmlspecialchars($titleFont, ENT_QUOTES, 'UTF-8');
    $bodyFontCss = htmlspecialchars($bodyFont, ENT_QUOTES, 'UTF-8');
    $safeUnsub = htmlspecialchars(nammu_mailing_unsubscribe_link($recipientEmail), ENT_QUOTES, 'UTF-8');
    $contentHtml = nammu_newsletter_expand_image_urls($contentHtml, $baseForAssets);
    $html = [];
    if ($fontsUrl !== '') {
        $html[] = '<link rel="stylesheet" href="' . htmlspecialchars($fontsUrl, ENT_QUOTES, 'UTF-8') . '">';
    }
    $html[] = '<style>h1,h2,h3,h4,h5,h6{font-family:' . $titleFontCss . ', Arial, sans-serif;} body,p,a,div,span{font-family:' . $bodyFontCss . ', Arial, sans-serif;} a{color:' . htmlspecialchars($ctaColor, ENT_QUOTES, 'UTF-8') . ';}</style>';
    $html[] = '<div style="font-family:' . $bodyFontCss . ', Arial, sans-serif; background:' . htmlspecialchars($outerBg, ENT_QUOTES, 'UTF-8') . '; padding:24px; color:' . htmlspecialchars($colorText, ENT_QUOTES, 'UTF-8') . ';">';
    $html[] = '  <div style="max-width:720px; margin:0 auto; background:' . htmlspecialchars($cardBg, ENT_QUOTES, 'UTF-8') . '; border:1px solid ' . htmlspecialchars($border, ENT_QUOTES, 'UTF-8') . '33; border-radius:12px; overflow:hidden;">';
    $html[] = '    <div style="background:' . htmlspecialchars($headerBg, ENT_QUOTES, 'UTF-8') . '; color:' . htmlspecialchars($headerText, ENT_QUOTES, 'UTF-8') . '; padding:18px 22px; text-align:center;">';
    if ($logoUrl !== '') {
        $html[] = '      <div style="margin-bottom:10px;"><img src="' . htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8') . '" alt="" style="width:64px; height:64px; object-fit:cover; border-radius:50%; box-shadow:0 4px 12px rgba(0,0,0,0.15); background:' . htmlspecialchars($cardBg, ENT_QUOTES, 'UTF-8') . ';"></div>';
    }
    $html[] = '      <div style="font-size:14px; opacity:0.9; margin-bottom:4px;">' . htmlspecialchars($authorName, ENT_QUOTES, 'UTF-8') . '</div>';
    $html[] = '      <div style="font-size:20px; font-weight:700;">' . htmlspecialchars($blogName, ENT_QUOTES, 'UTF-8') . '</div>';
    $html[] = '    </div>';
    $html[] = '    <div style="padding:22px;">';
    $html[] = '      <h2 style="margin:0 0 20px 0; font-size:32px; line-height:1.15; color:' . htmlspecialchars($colorH2, ENT_QUOTES, 'UTF-8') . '; font-family:' . $titleFontCss . ', Arial, sans-serif;">' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h2>';
    if ($imageUrl !== '') {
        $html[] = '      <div style="margin:0 0 14px 0;"><img src="' . htmlspecialchars($imageUrl, ENT_QUOTES, 'UTF-8') . '" alt="" style="width:100%; display:block; border-radius:12px; border:1px solid ' . htmlspecialchars($border, ENT_QUOTES, 'UTF-8') . '33;"></div>';
    }
    if ($contentHtml !== '') {
        $html[] = '      <div style="margin:0; line-height:1.75; font-size:18px; color:' . htmlspecialchars($colorText, ENT_QUOTES, 'UTF-8') . '; font-family:' . $bodyFontCss . ', Arial, sans-serif;">' . $contentHtml . '</div>';
    }
    $contact = nammu_contact_settings_from_config($settings);
    $signatureItems = (!empty($contact['signature'] ?? false)) ? nammu_contact_signature_items($contact) : [];
    if (!empty($signatureItems)) {
        $html[] = '      <div style="margin:22px 0 0 0; text-align:right; font-family:' . $titleFontCss . ', Arial, sans-serif; font-size:32px; line-height:1.2; font-weight:600; color:' . htmlspecialchars($signatureColor, ENT_QUOTES, 'UTF-8') . ';">';
        foreach ($signatureItems as $item) {
            $html[] = '        <div><a href="' . htmlspecialchars($item['href'], ENT_QUOTES, 'UTF-8') . '" style="color:' . htmlspecialchars($signatureColor, ENT_QUOTES, 'UTF-8') . '; text-decoration:none;">' . htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') . '</a></div>';
        }
        $html[] = '      </div>';
    }
    if ($link !== '') {
        $html[] = '      <p style="margin:20px 0 0 0;">';
        $html[] = '        <a href="' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '" style="display:inline-block; background:' . htmlspecialchars($ctaColor, ENT_QUOTES, 'UTF-8') . '; color:' . htmlspecialchars($ctaText, ENT_QUOTES, 'UTF-8') . '; padding:14px 18px; border-radius:10px; text-decoration:none; font-weight:600;">Visitar el sitio</a>';
        $html[] = '      </p>';
    }
    $html[] = '    </div>';
    $html[] = '    <div style="padding:16px 22px; background:' . htmlspecialchars($footerBg, ENT_QUOTES, 'UTF-8') . '; border-top:1px solid ' . htmlspecialchars($border, ENT_QUOTES, 'UTF-8') . '33; font-size:13px; color:' . htmlspecialchars($footerText, ENT_QUOTES, 'UTF-8') . '; opacity:0.8;">';
    $html[] = '      <p style="margin:0 0 6px 0;">Recibes este email porque estás suscrito a las comunicaciones de ' . htmlspecialchars($blogName, ENT_QUOTES, 'UTF-8') . '.</p>';
    $html[] = '      <p style="margin:0;"><a href="' . $safeUnsub . '" style="color:' . htmlspecialchars($ctaColor, ENT_QUOTES, 'UTF-8') . ';">Puedes darte de baja pulsando aquí</a>.</p>';
    $html[] = '    </div>';
    $html[] = '  </div>';
    $html[] = '</div>';
    return implode('', $html);
}
