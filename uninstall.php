<?php
/**
 * Cozzipay Uninstall
 * Runs when the plugin is deleted from WordPress.
 * Removes options and custom tables.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Remove options
$options = [
    'cozzipay_version',
    'cozzipay_mode',
    'cozzipay_public_key',
    'cozzipay_secret_key',
    'cozzipay_webhook_secret',
    'cozzipay_debug_mode',
    'cozzipay_payout_currency',
];
foreach ($options as $option) {
    delete_option($option);
}

// Remove custom tables
global $wpdb;
$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}cozzipay_transactions");
$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}cozzipay_payouts");
