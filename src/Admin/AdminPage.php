<?php

namespace MonolyticsWordPress\Admin;

final class AdminPage
{
    public function render(array $state, array $site_context, array $page_urls, $notice)
    {
        $summary = ConnectionSummary::build($state, $site_context);
        $connection_status = !empty($state['connected']) ? 'Connected' : 'Not connected';
        $track_data_layer_status = !empty($state['track_data_layer']) ? 'Enabled' : 'Disabled';
        $sessions_tracked = isset($state['sessions_tracked']) && null !== $state['sessions_tracked']
            ? number_format_i18n((int) $state['sessions_tracked'])
            : 'Unavailable';
        ?>
        <div class="wrap">
            <h1><?php echo esc_html__('Monolytics', 'monolytics'); ?></h1>
            <p><?php echo esc_html__('Connect your WordPress site to Monolytics and manage the installation directly from your WordPress admin panel.', 'monolytics'); ?></p>

            <?php $this->renderNotice($notice); ?>
            <?php $this->renderStatusSummary($summary); ?>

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
                            <td><?php echo esc_html($state['connected_at'] ?: 'Not connected yet'); ?></td>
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
                        <?php echo esc_html__('This site currently resolves to a local-only host. Monolytics blocks localhost, private network addresses, and test-only hostnames in the happy path.', 'monolytics'); ?>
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
                        <button type="button" class="button" disabled>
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

        ?>
        <div class="notice <?php echo esc_attr($notice_type); ?> is-dismissible">
            <p><?php echo esc_html($notice['message']); ?></p>
        </div>
        <?php
    }
}
