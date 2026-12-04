<?php

namespace MonolyticsWordPress\Admin;

final class AdminPage
{
    public function render(array $state, array $site_context, array $page_urls, $notice, $error_reporting_enabled = false)
    {
        $event = is_array($notice) && isset($notice['event']) ? (string) $notice['event'] : '';
        $summary = ConnectionSummary::build($state, $site_context, $event);
        $connection_status = !empty($state['connected']) ? 'Connected' : 'Not connected';
        // A lost connection clears the stored state, so the site was connected even
        // though no connection time is left to show.
        $connected_at = $state['connected_at'] ?: 'Not connected yet';
        if ('connection_lost' === $event && empty($state['connected'])) {
            $connected_at = __('No longer connected', 'monolytics');
        }
        $track_data_layer_status = !empty($state['track_data_layer']) ? 'Enabled' : 'Disabled';
        $sessions_tracked = isset($state['sessions_tracked']) && null !== $state['sessions_tracked']
            ? number_format_i18n((int) $state['sessions_tracked'])
            : 'Unavailable';
        ?>
        <div class="wrap">
            <h1><?php echo esc_html__('Monolytics', 'monolytics'); ?></h1>
            <?php if (empty($state['connected'])) : ?>
                <p><?php echo esc_html__('Connect your WordPress site to Monolytics and manage the installation directly from your WordPress admin panel.', 'monolytics'); ?></p>
            <?php endif; ?>

            <?php if (empty($summary['reports_event'])) : ?>
                <?php $this->renderNotice($notice); ?>
            <?php endif; ?>
            <?php $this->renderStatusSummary($summary); ?>
            <?php $this->renderNextStep($state, $page_urls); ?>

            <div class="card" style="max-width: 960px;">
                <h2><?php echo esc_html__('Connection', 'monolytics'); ?></h2>
                <table class="widefat striped" style="margin-bottom: 16px;">
                    <tbody>
                        <tr>
                            <td><strong><?php echo esc_html__('Connection status', 'monolytics'); ?></strong></td>
                            <td><?php echo esc_html($connection_status); ?></td>
                        </tr>
                        <tr>
                            <td><strong><?php echo esc_html__('Connected at', 'monolytics'); ?></strong></td>
                            <td><?php echo esc_html($connected_at); ?></td>
                        </tr>
                        <tr>
                            <td><strong><?php echo esc_html__('DataLayer event tracking', 'monolytics'); ?></strong></td>
                            <td><?php echo esc_html($track_data_layer_status); ?></td>
                        </tr>
                        <tr>
                            <td><strong><?php echo esc_html__('Sessions tracked', 'monolytics'); ?></strong></td>
                            <td><?php echo esc_html($sessions_tracked); ?></td>
                        </tr>
                    </tbody>
                </table>

                <?php if (!$site_context['publicly_connectable']) : ?>
                    <p class="description" style="margin-bottom: 16px;">
                        <?php echo esc_html__('Connect Monolytics is unavailable because this site uses a local-only address: localhost, a private network address, or a test-only hostname.', 'monolytics'); ?>
                    </p>
                <?php endif; ?>

                <div style="display: flex; gap: 12px; flex-wrap: wrap; align-items: center;">
                    <?php if (empty($state['connected'])) : ?>
                        <form method="post" action="<?php echo esc_url($page_urls['action_url']); ?>">
                            <input type="hidden" name="action" value="monolytics_start_auth" />
                            <?php wp_nonce_field('monolytics_start_auth'); ?>
                            <button type="submit" class="button button-primary" <?php disabled(!$site_context['publicly_connectable']); ?>>
                                <?php echo esc_html__('Connect Monolytics', 'monolytics'); ?>
                            </button>
                        </form>
                    <?php elseif (!empty($state['domain_id'])) : ?>
                        <a class="button" href="<?php echo esc_url($page_urls['open_monolytics_url']); ?>" target="_blank" rel="noopener noreferrer">
                            <?php echo esc_html__('Open Monolytics dashboard', 'monolytics'); ?>
                        </a>
                        <form
                            method="post"
                            action="<?php echo esc_url($page_urls['action_url']); ?>"
                            onsubmit="return window.confirm('Disconnect Monolytics from this WordPress site?');"
                        >
                            <input type="hidden" name="action" value="monolytics_disconnect" />
                            <?php wp_nonce_field('monolytics_disconnect'); ?>
                            <button type="submit" class="button button-secondary">
                                <?php echo esc_html__('Disconnect', 'monolytics'); ?>
                            </button>
                        </form>
                    <?php else : ?>
                        <button type="button" class="button" disabled aria-describedby="monolytics-dashboard-unavailable">
                            <?php echo esc_html__('Open Monolytics dashboard', 'monolytics'); ?>
                        </button>
                        <form
                            method="post"
                            action="<?php echo esc_url($page_urls['action_url']); ?>"
                            onsubmit="return window.confirm('Disconnect Monolytics from this WordPress site?');"
                        >
                            <input type="hidden" name="action" value="monolytics_disconnect" />
                            <?php wp_nonce_field('monolytics_disconnect'); ?>
                            <button type="submit" class="button button-secondary">
                                <?php echo esc_html__('Disconnect', 'monolytics'); ?>
                            </button>
                        </form>
                    <?php endif; ?>
                </div>

                <?php if (!empty($state['connected']) && empty($state['domain_id'])) : ?>
                    <p id="monolytics-dashboard-unavailable" class="description" style="margin-top: 12px;">
                        <?php echo esc_html__('The dashboard button turns on once Monolytics links this WordPress site to a site in your account.', 'monolytics'); ?>
                    </p>
                <?php endif; ?>
            </div>

            <div class="card" style="max-width: 960px;">
                <h2><?php echo esc_html__('Analytics settings', 'monolytics'); ?></h2>
                <p><?php echo esc_html__('Manage analytics settings for this WordPress installation.', 'monolytics'); ?></p>

                <form method="post" action="<?php echo esc_url($page_urls['action_url']); ?>">
                    <input type="hidden" name="action" value="monolytics_update_track_data_layer" />
                    <?php wp_nonce_field('monolytics_update_track_data_layer'); ?>

                    <label for="monolytics-track-data-layer" style="display: inline-flex; gap: 8px; align-items: center;">
                        <input
                            id="monolytics-track-data-layer"
                            type="checkbox"
                            name="track_data_layer"
                            value="1"
                            <?php checked(!empty($state['track_data_layer'])); ?>
                            <?php disabled(empty($state['installation_id'])); ?>
                        />
                        <span><?php echo esc_html__('Intercept dataLayer events', 'monolytics'); ?></span>
                    </label>

                    <div style="margin-top: 16px;">
                        <button type="submit" class="button button-secondary" <?php disabled(empty($state['installation_id'])); ?>>
                            <?php echo esc_html__('Save analytics settings', 'monolytics'); ?>
                        </button>
                    </div>
                </form>
            </div>

            <div class="card" style="max-width: 960px;">
                <h2><?php echo esc_html__('Error reporting', 'monolytics'); ?></h2>
                <p><?php echo esc_html__('When enabled on a publicly reachable site, an error the plugin meets while connecting to Monolytics, refreshing the connection status, saving analytics settings, or disconnecting from Monolytics is sent to Sentry (sentry.io), the error tracking service Monolytics uses. A report contains the error message and stack trace, the plugin version, the site URL and name, and the Monolytics installation identifier. Reporting is off until you turn it on.', 'monolytics'); ?></p>

                <form method="post" action="<?php echo esc_url($page_urls['action_url']); ?>">
                    <input type="hidden" name="action" value="monolytics_update_error_reporting" />
                    <?php wp_nonce_field('monolytics_update_error_reporting'); ?>

                    <label for="monolytics-error-reporting" style="display: inline-flex; gap: 8px; align-items: center;">
                        <input
                            id="monolytics-error-reporting"
                            type="checkbox"
                            name="error_reporting"
                            value="1"
                            <?php checked((bool) $error_reporting_enabled); ?>
                        />
                        <span><?php echo esc_html__('Send plugin error reports to Monolytics through Sentry', 'monolytics'); ?></span>
                    </label>

                    <div style="margin-top: 16px;">
                        <button type="submit" class="button button-secondary">
                            <?php echo esc_html__('Save error reporting setting', 'monolytics'); ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>
        <?php
    }

    public function renderAuthCallbackFallback()
    {
        ?>
        <div class="wrap">
            <h1><?php echo esc_html__('Finishing Monolytics connection', 'monolytics'); ?></h1>
            <p><?php echo esc_html__('If the page does not redirect automatically, return to the Monolytics plugin page and try the connection again.', 'monolytics'); ?></p>
        </div>
        <?php
    }

    /**
     * The step after connecting: open the site's visit recordings in the
     * Monolytics cabinet. Shown only once the connection is linked to a site in
     * the account, since the cabinet link needs that site, and while the site
     * prints the tracker (Plugin::injectTrackerScript), since only then are
     * visits recorded.
     */
    private function renderNextStep(array $state, array $page_urls)
    {
        if (
            empty($state['connected']) ||
            empty($state['domain_id']) ||
            empty($state['local_tracking_enabled']) ||
            empty($state['domain_code']) ||
            empty($page_urls['visits_url'])
        ) {
            return;
        }

        $has_visits = !empty($state['last_session_registered_at']);

        ?>
        <div class="card" style="max-width: 960px;">
            <h2 style="display: flex; gap: 8px; align-items: center;">
                <svg width="20" height="20" viewBox="0 0 256 256" aria-hidden="true" focusable="false">
                    <rect width="256" height="256" rx="56" fill="#1B2531"/>
                    <path d="M128 66L178 147C165 155 147.5 160 128 160C108.5 160 91 155 78 147L128 66Z" fill="#FFFFFF"/>
                </svg>
                <span><?php echo esc_html__('Next step: watch visit recordings', 'monolytics'); ?></span>
            </h2>
            <?php if ($has_visits) : ?>
                <p><?php echo esc_html__('Monolytics is recording visits to this site. Open the recordings to see how people move through your pages and where they leave.', 'monolytics'); ?></p>
            <?php else : ?>
                <p><?php echo esc_html__('No visits are recorded yet. Monolytics records a visit when someone opens a page of this site, and the first recordings appear in Monolytics after that visit.', 'monolytics'); ?></p>
            <?php endif; ?>
            <p>
                <a class="button button-primary" href="<?php echo esc_url($page_urls['visits_url']); ?>" target="_blank" rel="noopener noreferrer">
                    <?php echo esc_html__('Open visit recordings', 'monolytics'); ?>
                </a>
            </p>
        </div>
        <?php
    }

    private function renderStatusSummary(array $summary)
    {
        $tone = isset($summary['tone']) ? (string) $summary['tone'] : 'info';
        $title = isset($summary['title']) ? (string) $summary['title'] : 'Monolytics status';
        $message = isset($summary['message']) ? (string) $summary['message'] : '';

        $notice_type = 'notice-info';
        if ('success' === $tone) {
            $notice_type = 'notice-success';
        } elseif ('warning' === $tone) {
            $notice_type = 'notice-warning';
        } elseif ('error' === $tone) {
            $notice_type = 'notice-error';
        }

        ?>
        <div class="notice <?php echo esc_attr($notice_type); ?>" style="margin: 16px 0; padding: 12px 16px;">
            <p style="margin: 0 0 4px;"><strong><?php echo esc_html($title); ?></strong></p>
            <p style="margin: 0;"><?php echo esc_html($message); ?></p>
        </div>
        <?php
    }

    private function renderNotice($notice)
    {
        if (!is_array($notice) || empty($notice['message'])) {
            return;
        }

        $notice_type = 'notice-info';
        if ('success' === $notice['type']) {
            $notice_type = 'notice-success';
        } elseif ('error' === $notice['type']) {
            $notice_type = 'notice-error';
        }

        $detail = isset($notice['detail']) ? (string) $notice['detail'] : '';

        ?>
        <div class="notice <?php echo esc_attr($notice_type); ?> is-dismissible">
            <p><?php echo esc_html($notice['message']); ?></p>
            <?php if ('' !== $detail) : ?>
                <p class="description">
                    <?php
                    /* translators: %s: the technical error text WordPress or Monolytics returned. */
                    echo esc_html(sprintf(__('Technical details: %s', 'monolytics'), $detail));
                    ?>
                </p>
            <?php endif; ?>
        </div>
        <?php
    }
}
