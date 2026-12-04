<?php

namespace MonolyticsWordPress\Admin;

final class ConnectionSummary
{
    /**
     * The status notice the plugin page shows for the connection state.
     *
     * @param array  $state        The plugin's normalized connection state.
     * @param array  $site_context SiteContext::detect().
     * @param string $event        The connection event this page load reports
     *                             (`connected`, `connection_lost`) or ''. When the
     *                             summary reports the event itself, `reports_event`
     *                             is true and the page shows no second notice.
     */
    public static function build(array $state, array $site_context, $event = '')
    {
        $summary = self::buildForState($state, $site_context, (string) $event);
        if (!isset($summary['reports_event'])) {
            $summary['reports_event'] = false;
        }

        return $summary;
    }

    private static function buildForState(array $state, array $site_context, $event)
    {
        // On a local-only host the "Public site required" summary explains why Connect is
        // unavailable, so the lost connection keeps its own notice there.
        if ('connection_lost' === $event && empty($state['connected']) && $site_context['publicly_connectable']) {
            return array(
                'tone' => 'error',
                'title' => __('Connection lost', 'monolytics'),
                'message' => __('The Monolytics connection is no longer active. Connect Monolytics again.', 'monolytics'),
                'reports_event' => true,
            );
        }

        if (!$site_context['publicly_connectable'] && empty($state['connected'])) {
            return array(
                'tone' => 'error',
                'title' => __('Public site required', 'monolytics'),
                'message' => __('Monolytics connects only sites that are reachable from the internet. Open this WordPress site on its public address to connect it.', 'monolytics'),
            );
        }

        if (empty($state['connected'])) {
            return array(
                'tone' => 'info',
                'title' => __('Connect this site', 'monolytics'),
                'message' => __('Connect Monolytics to link this WordPress site without manual tracking code setup.', 'monolytics'),
            );
        }

        if (empty($state['domain_id'])) {
            return array(
                'tone' => 'warning',
                'title' => __('Dashboard not ready yet', 'monolytics'),
                'message' => __('This site is connected, but Monolytics has not linked it to a site in your account, so the dashboard cannot open. Disconnect and connect Monolytics again to link it.', 'monolytics'),
            );
        }

        // The backend reports `traffic_not_detected` for every connected site until its
        // first session arrives: that is the normal wait, not a setup problem.
        $warning = isset($state['warning_status_code']) ? (string) $state['warning_status_code'] : '';
        $awaits_first_traffic = empty($state['last_session_registered_at'])
            && in_array($warning, array('', 'traffic_not_detected'), true);

        if ('' !== $warning && !$awaits_first_traffic) {
            return array(
                'tone' => 'warning',
                'title' => __('Action recommended', 'monolytics'),
                'message' => __('Monolytics reported a setup warning for this site. Open the Monolytics dashboard to review the current diagnosis.', 'monolytics'),
            );
        }

        if (empty($state['last_session_registered_at'])) {
            return array(
                'tone' => 'warning',
                'title' => __('Waiting for first traffic', 'monolytics'),
                'message' => __('This site is connected, but Monolytics has not reported a recent session yet.', 'monolytics'),
            );
        }

        if ('connected' === $event) {
            return array(
                'tone' => 'success',
                'title' => __('Connected', 'monolytics'),
                'message' => __('Monolytics connected successfully.', 'monolytics'),
                'reports_event' => true,
            );
        }

        return array(
            'tone' => 'success',
            'title' => __('Connected', 'monolytics'),
            'message' => __('Monolytics is connected for this WordPress site.', 'monolytics'),
        );
    }
}
