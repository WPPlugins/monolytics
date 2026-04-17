<?php

namespace MonolyticsWordPress\Admin;

final class ConnectionSummary
{
    public static function build(array $state, array $site_context)
    {
        if (!$site_context['publicly_connectable'] && empty($state['connected'])) {
            return array(
                'tone' => 'error',
                'title' => 'Public site required',
                'message' => 'Monolytics connect is blocked for local-only hosts. Switch this WordPress site to a publicly reachable origin before starting the happy path.',
            );
        }

        if (empty($state['connected'])) {
            return array(
                'tone' => 'info',
                'title' => 'Connect this site',
                'message' => 'Connect Monolytics to link this WordPress site without manual tracking code setup.',
            );
        }

        if (!empty($state['warning_status_code'])) {
            return array(
                'tone' => 'warning',
                'title' => 'Action recommended',
                'message' => 'Monolytics reported a setup warning for this site. Open the Monolytics dashboard to review the current diagnosis.',
            );
        }

        if (empty($state['last_session_registered_at'])) {
            return array(
                'tone' => 'warning',
                'title' => 'Waiting for first traffic',
                'message' => 'This site is connected, but Monolytics has not reported a recent session yet.',
            );
        }

        return array(
            'tone' => 'success',
            'title' => 'Connected',
            'message' => 'Monolytics is connected for this WordPress site.',
        );
    }
}
