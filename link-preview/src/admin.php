<?php

namespace YourlsLinkPreview;

function preview_action_url(string $keyword): string
{
    return yourls_admin_url('admin-ajax.php') . '?' . http_build_query([
        'action' => 'ylp_load',
        'keyword' => $keyword,
        'nonce' => yourls_create_nonce('ylp_load:' . $keyword),
    ]);
}

function preview_action(array $actions, string $keyword): array
{
    if (!defined('YOURLS_USER')) {
        return $actions;
    }
    $preview = [
        'ylp_preview' => [
            'href' => escape(preview_action_url($keyword)),
            'id' => 'ylp-preview-' . substr(hash('sha256', $keyword), 0, 20),
            'title' => 'Open link preview',
            'anchor' => 'Preview',
        ],
    ];

    $position = array_search('delete', array_keys($actions), true);
    return $position === false
        ? $actions + $preview
        : array_slice($actions, 0, $position, true) + $preview + array_slice($actions, $position, null, true);
}

function admin_dialog(array $args): void
{
    if (!yourls_is_admin() || !defined('YOURLS_USER') || $args[0] !== 'index') {
        return;
    }
    $root = dirname(__DIR__);
    $assets = escape(dirname(yourls_plugin_url($root . '/plugin.php')) . '/assets');
    $cssVersion = filemtime($root . '/assets/admin.css');
    $scriptVersion = filemtime($root . '/assets/admin.js');
    ?>
    <link rel="stylesheet" href="<?= $assets ?>/admin.css?v=<?= $cssVersion ?>">
    <script defer src="<?= $assets ?>/admin.js?v=<?= $scriptVersion ?>"></script>
    <dialog id="ylp-dialog" aria-labelledby="ylp-heading" lang="en">
        <form novalidate>
            <header>
                <div class="ylp-header">
                    <h2 id="ylp-heading" tabindex="-1" autofocus>Link preview</h2>
                    <input type="button" class="button ylp-copy" value="Copy link" aria-label="Copy short link" disabled>
                </div>
                <p class="ylp-short"></p>
                <p class="ylp-copy-status ylp-visually-hidden" role="status"></p>
            </header>
            <div class="ylp-content">
                <article class="ylp-card" aria-label="Preview card">
                    <p class="ylp-loading" role="status"></p>
                    <div class="ylp-details">
                        <div class="ylp-media" hidden>
                            <img alt="" hidden>
                            <p class="ylp-image-status" role="status" hidden></p>
                        </div>
                        <div>
                            <div class="ylp-domain"></div>
                            <strong class="ylp-title"></strong>
                            <p class="ylp-description" hidden></p>
                        </div>
                    </div>
                </article>
                <label class="ylp-toggle">
                    <input type="checkbox" name="enabled" disabled>
                    Override public preview
                </label>
                <fieldset class="ylp-fields" hidden>
                    <label>Title<input class="text" name="title" type="text" maxlength="160"></label>
                    <label>
                        <span class="ylp-field-heading">
                            <span>Description</span>
                            <small id="ylp-description-length"></small>
                        </span>
                        <textarea name="description" rows="5" maxlength="500" aria-describedby="ylp-description-length"></textarea>
                    </label>
                    <label>Image URL<input class="text" name="image_url" type="url" maxlength="2048" placeholder="https://"></label>
                </fieldset>
            </div>
            <footer class="ylp-footer">
                <p class="ylp-status" role="status"></p>
                <div class="ylp-footer-actions">
                    <input type="button" class="button ylp-cancel" value="Cancel">
                    <input type="submit" class="button ylp-save" value="Save" disabled>
                </div>
            </footer>
        </form>
    </dialog>
    <?php
}

function request_text(string $field): string
{
    $value = $_POST[$field] ?? '';
    return is_string($value) ? $value : '';
}

function json_reply(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE);
}

function admin_request(string $action): void
{
    if (!yourls_is_admin() || !defined('YOURLS_AJAX') || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        json_reply(['error' => 'This action requires an admin POST request.'], 405);
        return;
    }
    if (!defined('YOURLS_USER')) {
        json_reply(['error' => 'Sign in to the YOURLS admin area.'], 403);
        return;
    }
    $keyword = request_text('keyword');
    if ($keyword === '' || $keyword !== yourls_sanitize_keyword($keyword)) {
        json_reply(['error' => 'Invalid short link.'], 400);
        return;
    }
    if (!hash_equals(yourls_create_nonce('ylp_' . $action . ':' . $keyword), request_text('nonce'))) {
        json_reply(['error' => 'Reload the admin page and try again.'], 403);
        return;
    }

    try {
        $link = link_record($keyword);
        if (!$link) {
            json_reply(['error' => 'This short link no longer exists.'], 404);
            return;
        }
        $version = hash('sha256', $link['timestamp'] . "\n" . $link['url']);
        $mode = request_text('mode');
        if (($action === 'save' || $mode !== '') && !hash_equals($version, request_text('version'))) {
            json_reply(['error' => 'The short link has changed. Close and reopen the preview.'], 409);
            return;
        }
        if ($action === 'save') {
            save_request($keyword, $link);
        } elseif ($mode === 'original') {
            json_reply(['original' => original_card($link['url'])]);
        } elseif ($mode === 'image') {
            image_reply(request_text('image_url'));
        } else {
            $draft = saved_card($keyword, $link);
            json_reply([
                'shortUrl' => yourls_link($keyword),
                'domain' => parse_url($link['url'], PHP_URL_HOST) ?: '',
                'draft' => $draft,
                'cardVersion' => card_version($draft),
                'version' => $version,
                'saveNonce' => yourls_create_nonce('ylp_save:' . $keyword),
            ]);
        }
    } catch (\Throwable $error) {
        error_log('YOURLS Link Preview: admin request failed.');
        json_reply(['error' => 'Could not process the preview. Try again.'], 500);
    }
}

function save_request(string $keyword, array $link): void
{
    $enabled = request_text('enabled') === '1';
    $hasDraft = request_text('hasDraft') === '1';
    $existing = saved_card($keyword, $link);
    $version = request_text('cardVersion');
    if (!hash_equals(card_version($existing), $version)) {
        json_reply(['error' => 'This preview has changed. Close and reopen the preview.'], 409);
        return;
    }

    $fields = [];
    foreach (['title' => 160, 'description' => 500, 'image_url' => 2048] as $name => $limit) {
        $value = $hasDraft ? request_text($name) : ($existing[$name] ?? '');
        $value = trim($value);
        if (
            strlen($value) > $limit * 4
            || !mb_check_encoding($value, 'UTF-8')
            || mb_strlen($value) > $limit
            || strpos($value, "\0") !== false
        ) {
            json_reply(['error' => 'One or more fields are too long or contain invalid characters.'], 422);
            return;
        }
        $fields[$name] = $value;
    }
    $imageParts = strlen($fields['image_url']) <= 2048 ? web_url($fields['image_url'], true) : null;
    if ($enabled && ($fields['title'] === '' || $fields['description'] === '' || !$imageParts)) {
        json_reply(['error' => 'Enter a title, a description and a public HTTPS image URL.'], 422);
        return;
    }
    if ($enabled && !preview_image($fields['image_url'])) {
        json_reply(['error' => 'The image could not be loaded. Use a publicly accessible image URL.'], 422);
        return;
    }
    if (!$imageParts) {
        $fields['image_url'] = $existing['image_url'] ?? '';
    }
    $fieldsToSave = $existing || $enabled || $hasDraft ? $fields : null;
    if (!store_card($keyword, $link, $version, $enabled, $fieldsToSave)) {
        json_reply(['error' => 'The short link or preview has changed. Close and reopen the preview.'], 409);
        return;
    }
    json_reply(['saved' => true]);
}

function image_reply(string $url): void
{
    $image = preview_image($url);
    if (!$image) {
        json_reply(['error' => 'Image unavailable.'], 404);
        return;
    }
    header('Content-Type: ' . $image['type']);
    header('X-Content-Type-Options: nosniff');
    echo $image['body'];
}
