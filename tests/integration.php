<?php

use function YourlsLinkPreview\{card_version, link_record, saved_card, store_card};

if (PHP_SAPI !== 'cli' || $argc !== 2) {
    fwrite(STDERR, "Usage: php tests/integration.php /path/to/yourls\n");
    exit(1);
}

require rtrim($argv[1], '/\\') . '/includes/load-yourls.php';

if (!function_exists('YourlsLinkPreview\\store_card')) {
    throw new RuntimeException('Activate YOURLS Link Preview in the test instance first.');
}

$keyword = 'ylptest' . bin2hex(random_bytes(6));
$result = yourls_add_new_link('https://example.org/?test=' . $keyword, $keyword, 'Link Preview integration test');
if (($result['status'] ?? '') !== 'success') {
    throw new RuntimeException('Could not create the test short link.');
}

try {
    $link = link_record($keyword);
    $version = card_version(saved_card($keyword, $link));
    $firstDraft = ['title' => 'First editor', 'description' => '', 'image_url' => ''];
    if (!store_card($keyword, $link, $version, false, $firstDraft)) {
        throw new RuntimeException('The first editor could not save the draft.');
    }

    $secondDraft = array_replace($firstDraft, ['title' => 'Second editor']);
    if (store_card($keyword, $link, $version, false, $secondDraft)) {
        throw new RuntimeException('The second editor saved an outdated draft.');
    }
    if (saved_card($keyword, $link)['title'] !== $firstDraft['title']) {
        throw new RuntimeException('The stale save replaced the current draft.');
    }
} finally {
    yourls_delete_link_by_keyword($keyword);
}

echo "YOURLS Link Preview integration test passed.\n";
