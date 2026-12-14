<?php
/*
Plugin Name: YOURLS Link Preview
Plugin URI: https://github.com/scharez/yourls-link-preview
Description: Customize the social card of individual short links.
Version: 1.0.0
Author: scharez
Author URI: https://github.com/scharez
*/

namespace YourlsLinkPreview;

if (!defined('YOURLS_ABSPATH')) {
    exit;
}

require_once __DIR__ . '/src/cards.php';
require_once __DIR__ . '/src/fetch.php';
require_once __DIR__ . '/src/admin.php';
require_once __DIR__ . '/src/redirect.php';

yourls_add_action('activated_' . yourls_plugin_basename(__FILE__), __NAMESPACE__ . '\install_cards');
yourls_add_filter('table_add_row_action_array', __NAMESPACE__ . '\preview_action', 10, 2);
yourls_add_filter('edit_link', __NAMESPACE__ . '\edit_card', 10, 4);
yourls_add_action('delete_link', __NAMESPACE__ . '\delete_card');
yourls_add_action('insert_link', __NAMESPACE__ . '\clear_new_keyword');
yourls_add_action('html_footer', __NAMESPACE__ . '\admin_dialog');
yourls_add_action('yourls_ajax_ylp_load', static function (): void {
    admin_request('load');
});
yourls_add_action('yourls_ajax_ylp_save', static function (): void {
    admin_request('save');
});
yourls_add_action('redirect_shorturl', __NAMESPACE__ . '\preview_redirect', 1);
