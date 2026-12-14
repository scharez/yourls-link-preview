<?php

namespace YourlsLinkPreview;

function is_preview_request(string $agent): bool
{
    return (bool) preg_match('/(?<![\w-])(?:WhatsApp|facebookexternalhit|Facebot|Discordbot|Twitterbot)(?![\w-])/i', $agent);
}

function preview_html(string $shortUrl, string $target, array $card): string
{
    $title = escape($card['title']);
    $description = escape($card['description']);
    $image = escape($card['image_url']);
    $shortUrl = escape($shortUrl);
    $target = escape($target);

    return <<<HTML
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>$title</title>
<meta name="description" content="$description">
<meta property="og:type" content="website">
<meta property="og:url" content="$shortUrl">
<meta property="og:title" content="$title">
<meta property="og:description" content="$description">
<meta property="og:image" content="$image">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="$title">
<meta name="twitter:description" content="$description">
<meta name="twitter:image" content="$image">
</head>
<body>
<main><h1>$title</h1><p>$description</p><p><a href="$target">Continue to the destination</a></p></main>
</body>
</html>
HTML;
}

function preview_redirect(array $args): void
{
    if (
        headers_sent()
        || !in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)
        || !is_preview_request($_SERVER['HTTP_USER_AGENT'] ?? '')
    ) {
        return;
    }

    [$target, $keyword] = $args;
    if (!web_url($target)) {
        return;
    }
    try {
        $link = link_record($keyword);
        $card = $link && $link['url'] === $target ? saved_card($keyword, $link) : null;
        if (empty($card['enabled'])) {
            return;
        }
        $html = preview_html(yourls_link($keyword), $target, $card);
    } catch (\Throwable $error) {
        return;
    }

    header_remove('Location');
    http_response_code(200);
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store');
    header('Vary: User-Agent', false);
    yourls_robots_tag_header();
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        echo $html;
    }
    exit;
}
