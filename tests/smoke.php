<?php

require __DIR__ . '/../link-preview/src/cards.php';
require __DIR__ . '/../link-preview/src/fetch.php';
require __DIR__ . '/../link-preview/src/redirect.php';

use function YourlsLinkPreview\{absolute_url, card_version, is_preview_request, preview_html, public_ip, web_url};

function expect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

foreach (['WhatsApp/2.0', 'facebookexternalhit/1.1', 'Facebot', 'Mozilla/5.0 (compatible; Discordbot/2.0)', 'Twitterbot/1.0'] as $agent) {
    expect(is_preview_request($agent), 'Expected to recognize ' . $agent);
}
foreach (['', 'Mozilla/5.0', 'SomeDiscordbot/2.0', 'Twitterbot-test'] as $agent) {
    expect(!is_preview_request($agent), 'Expected to ignore ' . $agent);
}

expect(public_ip('8.8.8.8'), 'Public IPv4 should pass.');
expect(public_ip('2606:4700:4700::1111'), 'Public IPv6 should pass.');
foreach (['127.0.0.1', '10.0.0.1', '169.254.1.1', '100.64.0.1', '::1', '::ffff:127.0.0.1', '2002:7f00:1::'] as $address) {
    expect(!public_ip($address), 'Non-public or transition address accepted: ' . $address);
}

expect(web_url('https://example.org/a?x=1&y=2', true) !== null, 'Expected valid absolute HTTPS URL.');
foreach (['//example.org/a', 'http://example.org/', 'https://user@example.org/', 'https://example.org/a b', 'https://example.org/a\\b'] as $url) {
    expect(web_url($url, true) === null, 'Invalid image URL accepted: ' . $url);
}
expect(absolute_url('https://example.org/path/page', 'image.png') === 'https://example.org/path/image.png', 'Relative image URL.');
expect(absolute_url('https://example.org/path/page', '//cdn.example.org/image.png') === 'https://cdn.example.org/image.png', 'Network-path image URL.');

$draft = ['enabled' => false, 'title' => 'Draft'];
expect(card_version(null) !== card_version($draft), 'Creating a draft must change its version.');
expect(card_version($draft) !== card_version(array_replace($draft, ['title' => 'Edited'])), 'Editing a draft must change its version.');
expect(card_version($draft) !== card_version(array_replace($draft, ['enabled' => true])), 'Toggling a draft must change its version.');

$html = preview_html('https://sho.rt/google', 'https://example.org/?x=1&y=2', [
    'title' => 'A < B',
    'description' => 'A "quote"',
    'image_url' => 'https://example.org/image.png',
]);
expect(str_contains($html, 'property="og:url" content="https://sho.rt/google"'), 'Open Graph URL should be the short link.');
expect(str_contains($html, '<title>A &lt; B</title>'), 'Title should be escaped.');
expect(str_contains($html, 'content="A &quot;quote&quot;"'), 'Metadata should be escaped.');
expect(str_contains($html, 'href="https://example.org/?x=1&amp;y=2"'), 'Target parameters should be preserved.');
expect(str_contains($html, 'name="twitter:card" content="summary_large_image"'), 'Expected large X card.');

echo "YOURLS Link Preview smoke test passed.\n";
