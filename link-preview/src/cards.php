<?php

namespace YourlsLinkPreview;

function cards_table(): string
{
    return '`' . str_replace('`', '``', YOURLS_DB_PREFIX . 'ylp_cards') . '`';
}

function links_table(): string
{
    return '`' . str_replace('`', '``', YOURLS_DB_TABLE_URL) . '`';
}

function install_cards(): void
{
    $db = yourls_get_db('write-ylp-install');
    $cards = cards_table();
    $links = links_table();
    $db->perform("CREATE TABLE IF NOT EXISTS $cards (
        keyword VARCHAR(100) NOT NULL PRIMARY KEY,
        enabled TINYINT(1) NOT NULL,
        title TEXT NOT NULL,
        description TEXT NOT NULL,
        image_url TEXT NOT NULL,
        target_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        link_created DATETIME NOT NULL
    ) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin");
    $db->perform("DELETE card FROM $cards card LEFT JOIN $links link ON link.keyword = card.keyword
        WHERE link.keyword IS NULL OR link.timestamp <> card.link_created OR BINARY SHA2(link.url, 256) <> card.target_hash");
}

function link_record(string $keyword): ?array
{
    $links = links_table();
    return yourls_get_db('read-ylp-link')->fetchOne(
        "SELECT url, timestamp FROM $links WHERE keyword = :keyword", ['keyword' => $keyword]
    ) ?: null;
}

function saved_card(string $keyword, array $link): ?array
{
    $cards = cards_table();
    $row = yourls_get_db('read-ylp-card')->fetchOne(
        "SELECT enabled, title, description, image_url, target_hash FROM $cards
         WHERE keyword = :keyword AND link_created = :created",
        ['keyword' => $keyword, 'created' => $link['timestamp']]
    );
    if (!$row) {
        return null;
    }

    $row['enabled'] = (bool)$row['enabled'] && $row['target_hash'] === hash('sha256', $link['url']);
    unset($row['target_hash']);
    return $row;
}

function store_card(string $keyword, array $link, bool $enabled, array $fields): void
{
    $cards = cards_table();
    $links = links_table();
    $fields += [
        'keyword' => $keyword,
        'enabled' => (int)$enabled,
        'hash' => hash('sha256', $link['url']),
        'created' => $link['timestamp'],
    ];
    yourls_get_db('write-ylp-card')->perform(
        "INSERT INTO $cards (keyword, enabled, title, description, image_url, target_hash, link_created)
         SELECT keyword, :enabled, :title, :description, :image_url, :hash, timestamp FROM $links
         WHERE keyword = :keyword AND timestamp = :created AND BINARY url = :url
         ON DUPLICATE KEY UPDATE enabled = VALUES(enabled), title = VALUES(title),
           description = VALUES(description), image_url = VALUES(image_url),
           target_hash = VALUES(target_hash), link_created = VALUES(link_created)",
        $fields + ['url' => $link['url']]
    );
}

function edit_card(array $result, string $url, string $keyword, string $newKeyword): array
{
    if (($result['status'] ?? '') !== 'success') {
        return $result;
    }

    if (defined('YOURLS_USER')) {
        $result['ylp_preview'] = preview_action_url($newKeyword);
    }
    try {
        $cards = cards_table();
        $links = links_table();
        yourls_get_db('write-ylp-edit')->perform(
            "UPDATE $cards card INNER JOIN $links link ON link.keyword = :new_keyword
                AND link.timestamp = card.link_created
             SET card.keyword = link.keyword, card.enabled = IF(card.target_hash = BINARY SHA2(link.url, 256), card.enabled, 0)
             WHERE card.keyword = :old_keyword",
            ['new_keyword' => $newKeyword, 'old_keyword' => $keyword]
        );
    } catch (\Throwable $error) {
        error_log('YOURLS Link Preview: could not update card after editing link.');
    }
    return $result;
}

function remove_card(string $keyword): void
{
    try {
        $cards = cards_table();
        yourls_get_db('write-ylp-delete')->perform("DELETE FROM $cards WHERE keyword = :keyword", ['keyword' => $keyword]);
    } catch (\Throwable $error) {
        error_log('YOURLS Link Preview: could not remove old card.');
    }
}

function delete_card(array $args): void
{
    [$keyword, $deleted] = $args;
    if ($deleted) {
        remove_card($keyword);
    }
}

function clear_new_keyword(array $args): void
{
    [$inserted, , $keyword] = $args;
    if ($inserted) {
        remove_card($keyword);
    }
}

function escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
