<?php

defined('WP_UNINSTALL_PLUGIN') || exit;

require_once __DIR__ . '/src/Autoloader.php';

\MonolyticsWordPress\Autoloader::register();

$monolytics_revoke_reachable = true;

$monolytics_uninstall_site = static function () use (&$monolytics_revoke_reachable) {
    global $wpdb;

    $state_store = new \MonolyticsWordPress\StateStore();
    $state = $state_store->getState();

    if ($monolytics_revoke_reachable && !empty($state['installation_refresh_token'])) {
        try {
            (new \MonolyticsWordPress\Http\ApiClient($state_store))->revokeRefreshToken(
                $state['installation_refresh_token']
            );
        } catch (\RuntimeException $exception) {
            $monolytics_revoke_reachable = false;
        }
    }

    delete_option(\MonolyticsWordPress\StateStore::OPTION_NAME);
    delete_option(\MonolyticsWordPress\StateStore::ACTIVATION_REDIRECT_OPTION);
    delete_option(\MonolyticsWordPress\StateStore::ERROR_REPORTING_OPTION);
    delete_option(\MonolyticsWordPress\Http\ApiClient::REFRESH_LOCK_OPTION);

    if (!isset($wpdb) || !isset($wpdb->options)) {
        return;
    }

    $like_patterns = array(
        $wpdb->esc_like('_transient_monolytics_plugin_notice_') . '%',
        $wpdb->esc_like('_transient_timeout_monolytics_plugin_notice_') . '%',
        $wpdb->esc_like('_transient_monolytics_plugin_pkce_') . '%',
        $wpdb->esc_like('_transient_timeout_monolytics_plugin_pkce_') . '%',
    );

    foreach ($like_patterns as $like_pattern) {
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall teardown must remove plugin-owned transient rows directly from options.
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
                $like_pattern
            )
        );
        // phpcs:enable
    }
};

if (is_multisite()) {
    foreach (get_sites(array('fields' => 'ids', 'number' => 0)) as $monolytics_site_id) {
        switch_to_blog((int) $monolytics_site_id);
        $monolytics_uninstall_site();
        restore_current_blog();
    }
} else {
    $monolytics_uninstall_site();
}
