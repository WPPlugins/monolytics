<?php

defined('WP_UNINSTALL_PLUGIN') || exit;

delete_option('monolytics_plugin_state');
delete_option('monolytics_plugin_activation_redirect');

if (!isset($wpdb) || !isset($wpdb->options)) {
    return;
}

$monolytics_like_patterns = array(
    $wpdb->esc_like('_transient_monolytics_plugin_notice_') . '%',
    $wpdb->esc_like('_transient_timeout_monolytics_plugin_notice_') . '%',
    $wpdb->esc_like('_transient_monolytics_plugin_pkce_') . '%',
    $wpdb->esc_like('_transient_timeout_monolytics_plugin_pkce_') . '%',
);

foreach ($monolytics_like_patterns as $monolytics_like_pattern) {
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall teardown must remove plugin-owned transient rows directly from options.
    $wpdb->query(
        $wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
            $monolytics_like_pattern
        )
    );
    // phpcs:enable
}
