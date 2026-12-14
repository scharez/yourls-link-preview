<?php

namespace YourlsLinkPreview;

function web_url(string $url, bool $httpsOnly = false): ?array
{
    if (strlen($url) > 4096 || preg_match('/[\x00-\x20\x7f\\\\]/', $url) || !filter_var($url, FILTER_VALIDATE_URL)) {
        return null;
    }

    $parts = parse_url($url);
    if (!isset($parts['scheme'], $parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
        return null;
    }
    $parts['scheme'] = strtolower($parts['scheme']);
    return in_array($parts['scheme'], $httpsOnly ? ['https'] : ['http', 'https'], true) ? $parts : null;
}

function absolute_url(string $base, string $reference): string
{
    $reference = trim($reference);
    if ($reference === '' || preg_match('/^[a-z][a-z0-9+.-]*:/i', $reference)) {
        return $reference;
    }
    $parts = parse_url($base);
    if (strpos($reference, '//') === 0) {
        return $parts['scheme'] . ':' . $reference;
    }

    $origin = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    $path = $parts['path'] ?? '/';
    if ($reference[0] === '#') {
        return explode('#', $base, 2)[0] . $reference;
    }
    if ($reference[0] === '?') {
        return $origin . $path . $reference;
    }
    $directory = substr($path, 0, strrpos($path, '/') + 1);
    return $origin . ($reference[0] === '/' ? '' : $directory) . $reference;
}

function public_ip(string $address): bool
{
    if (!filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)) {
        return false;
    }
    $firstByte = ord(inet_pton($address)[0]);
    return strpos($address, ':') === false
        ? $firstByte < 224
        : ($firstByte & 0xe0) === 0x20 && stripos($address, '2002:') !== 0;
}

function pinned_address(array $parts): ?string
{
    $host = strtolower(trim($parts['host'], '[]'));
    $siteHost = strtolower(rtrim((string)parse_url(YOURLS_SITE, PHP_URL_HOST), '.'));
    if (rtrim($host, '.') === trim($siteHost, '[]')) {
        return null;
    }
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        return public_ip($host) ? $host : null;
    }
    if (!preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,62}\.?$/i', $host)) {
        return null;
    }

    $addresses = [];
    foreach (@dns_get_record(rtrim($host, '.') . '.', DNS_A | DNS_AAAA) ?: [] as $record) {
        $address = $record['ip'] ?? $record['ipv6'] ?? null;
        if ($address !== null) {
            if (!public_ip($address)) {
                return null;
            }
            $addresses[] = $address;
        }
    }
    return $addresses[0] ?? null;
}

function fetch_resource(string $url, bool $image = false): ?array
{
    if (!function_exists('curl_init')) {
        return null;
    }
    $deadline = microtime(true) + 5;
    $limit = $image ? 4 * 1024 * 1024 : 512 * 1024;
    for ($hop = 0; $hop <= 3; $hop++) {
        $parts = web_url($url);
        if (!$parts) {
            return null;
        }
        $port = $parts['scheme'] === 'https' ? 443 : 80;
        if (($parts['port'] ?? $port) !== $port || !($address = pinned_address($parts))) {
            return null;
        }
        $remaining = (int)(($deadline - microtime(true)) * 1000);
        if ($remaining <= 0) {
            return null;
        }
        $body = '';
        $location = '';
        $handle = curl_init($url);
        $options = [
            CURLOPT_PROXY => '',
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT_MS => $remaining,
            CURLOPT_CONNECTTIMEOUT_MS => min(1800, $remaining),
            CURLOPT_USERAGENT => 'YOURLS-Link-Preview/1.0.0',
            CURLOPT_ENCODING => '',
            CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$location): int {
                if (stripos($line, 'HTTP/') === 0) {
                    $location = '';
                } elseif (stripos($line, 'Location:') === 0) {
                    $location = trim(substr($line, 9));
                }
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body, $limit): int {
                if (strlen($body) + strlen($chunk) > $limit) {
                    return 0;
                }
                $body .= $chunk;
                return strlen($chunk);
            },
        ];
        if (defined('CURLOPT_PROTOCOLS_STR')) {
            $options[CURLOPT_PROTOCOLS_STR] = 'HTTP,HTTPS';
        } else {
            $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
        }
        if (!filter_var(trim($parts['host'], '[]'), FILTER_VALIDATE_IP)) {
            $resolved = strpos($address, ':') !== false ? '[' . $address . ']' : $address;
            $options[CURLOPT_RESOLVE] = [$parts['host'] . ':' . $port . ':' . $resolved];
        }
        if (!curl_setopt_array($handle, $options)) {
            return null;
        }
        $success = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $type = strtolower(trim(explode(';', (string)curl_getinfo($handle, CURLINFO_CONTENT_TYPE), 2)[0]));

        if ($success === false) {
            return null;
        }
        if (in_array($status, [301, 302, 303, 307, 308], true) && $location !== '') {
            $url = absolute_url($url, $location);
            continue;
        }
        return $status === 200 ? ['body' => $body, 'type' => $type, 'url' => $url] : null;
    }
    return null;
}

function preview_image(string $url): ?array
{
    $image = fetch_resource($url, true);
    $info = $image ? @getimagesizefromstring($image['body']) : false;
    if (
        !$info
        || !in_array($info['mime'], ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)
        || $info[0] > 5000
        || $info[1] > 5000
    ) {
        return null;
    }
    return ['body' => $image['body'], 'type' => $info['mime']];
}

function original_card(string $url): ?array
{
    $page = fetch_resource($url);
    if (!$page || $page['type'] !== 'text/html') {
        return null;
    }

    $document = new \DOMDocument();
    if (!@$document->loadHTML('<?xml encoding="UTF-8">' . $page['body'], LIBXML_NONET)) {
        return null;
    }
    $meta = [];
    $head = $document->getElementsByTagName('head')->item(0);
    if (!$head) {
        return null;
    }
    foreach ($head->getElementsByTagName('meta') as $tag) {
        $key = strtolower(trim($tag->getAttribute('property') ?: $tag->getAttribute('name')));
        $value = trim($tag->getAttribute('content'));
        if ($value !== '') {
            $meta[$key] ??= $value;
        }
    }
    $title = $meta['og:title'] ?? $meta['twitter:title'] ?? trim($head->getElementsByTagName('title')->item(0)->textContent ?? '');
    $description = $meta['og:description'] ?? $meta['twitter:description'] ?? $meta['description'] ?? '';
    $reference = $meta['og:image:secure_url'] ?? $meta['og:image'] ?? $meta['twitter:image'] ?? '';
    $image = absolute_url($page['url'], $reference);
    $image = web_url($image) ? $image : '';
    if ($title === '' && $description === '' && $image === '') {
        return null;
    }
    return [
        'title' => mb_substr($title, 0, 160),
        'description' => mb_substr($description, 0, 500),
        'image_url' => $image,
        'domain' => parse_url($page['url'], PHP_URL_HOST),
    ];
}
