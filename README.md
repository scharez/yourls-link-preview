# YOURLS Link Preview

Set a custom title, description and image for individual YOURLS short links. Cards are opt-in per link.

## Installation

Requires YOURLS 1.10.6, an authenticated admin area and PHP 8.2+ with cURL, DOM and mbstring.

1. Copy the `link-preview` folder into your YOURLS `user/plugins/` directory.
2. Activate **YOURLS Link Preview** under **Manage Plugins**.

## Usage

1. Select **Preview** (the eye icon) in the link’s **Actions** column.
2. Select **Override public preview** and enter a title, description and public HTTPS image URL. The card updates as you type. Saving an enabled card requires a reachable JPEG, PNG, GIF or WebP image.
3. Select **Save** to publish the card. Use **Copy link** to copy the short URL.

Clear the checkbox and save to restore the destination’s preview and keep your draft. Changing the destination also disables the custom card.

## Behavior

- Recognized preview crawlers receive Open Graph and X Card metadata without adding a YOURLS click or log entry. Browsers and other requests follow the normal redirect.
- The admin dialog fetches destination metadata and images server-side. Those requests can appear in the destination’s logs. If YOURLS has extra hostnames, block outbound requests to those aliases as well.
- Exclude short URLs from shared proxy and CDN caches. Social platforms may still cache their cards.
- The dialog and icon follow YOURLS admin styles. Themes can target `#ylp-dialog` and `.button_ylp_preview`.

## Removal

Deactivate the plugin in **Manage Plugins**, then remove the `link-preview` folder. This preserves drafts, short links and click history.

To erase drafts and overrides, back up the database and drop only the plugin table. With the default YOURLS prefix, the command is `DROP TABLE yourls_ylp_cards;`.

## Development

Run `php tests/smoke.php`. Use `php tests/integration.php /path/to/yourls` on a test instance with the plugin active to check how concurrent edits are handled. See the [manual test checklist](tests/acceptance.md) for platform tests.

Licensed under the [MIT License](LICENSE).
