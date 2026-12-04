<?php

namespace MonolyticsWordPress;

final class StateStore
{
    const OPTION_NAME = 'monolytics_plugin_state';
    const ACTIVATION_REDIRECT_OPTION = 'monolytics_plugin_activation_redirect';
    const ERROR_REPORTING_OPTION = 'monolytics_error_reporting_enabled';

    public function getState()
    {
        $state = get_option(self::OPTION_NAME, array());

        if (!is_array($state)) {
            $state = array();
        }

        $defaults = $this->getDefaults();

        return array_merge($defaults, array_intersect_key($state, $defaults));
    }

    public function persistNormalizedState()
    {
        $state = $this->readFreshState();
        update_option(self::OPTION_NAME, $state, false);

        return $state;
    }

    public function saveConnection(array $bootstrap_response)
    {
        $state = $this->getState();
        $timestamp = $this->getCurrentTimestamp();

        $state['connected'] = true;
        $state['installation_id'] = (string) $bootstrap_response['installationId'];
        $state['domain_id'] = (string) $bootstrap_response['domainId'];
        $state['domain_code'] = (string) $bootstrap_response['domainCode'];
        $state['canonical_domain_url'] = (string) $bootstrap_response['canonicalDomainUrl'];
        $state['track_data_layer'] = (bool) $bootstrap_response['trackDataLayer'];
        $state['sessions_tracked'] = array_key_exists('sessionsTracked', $bootstrap_response)
            ? (int) $bootstrap_response['sessionsTracked']
            : null;
        $state['installation_status'] = (string) $bootstrap_response['installationStatus'];
        $state['installation_access_token'] = (string) $bootstrap_response['installationAccessToken'];
        $state['installation_refresh_token'] = (string) $bootstrap_response['installationRefreshToken'];
        $state['local_tracking_enabled'] = true;
        $state['warning_status_code'] = '';
        $state['last_session_registered_at'] = '';
        $state['connected_at'] = $timestamp;
        $state['last_status_synced_at'] = '';

        update_option(self::OPTION_NAME, $state, false);
    }

    public function applyRemoteStatus(array $status_response)
    {
        $state = $this->readFreshState();
        if (!$this->hasInstallation($state)) {
            return;
        }

        $timestamp = $this->getCurrentTimestamp();

        $state['connected'] = !empty($status_response['connected']);
        $state['last_status_synced_at'] = $timestamp;
        if ($state['connected'] && '' === $state['connected_at']) {
            $state['connected_at'] = $timestamp;
        }
        if (array_key_exists('installationId', $status_response)) {
            $state['installation_id'] = (string) ($status_response['installationId'] ?: '');
        }

        if (array_key_exists('domainId', $status_response)) {
            $state['domain_id'] = (string) ($status_response['domainId'] ?: '');
        }

        if (array_key_exists('domainCode', $status_response)) {
            $state['domain_code'] = (string) ($status_response['domainCode'] ?: '');
        }

        if (array_key_exists('canonicalDomainUrl', $status_response)) {
            $state['canonical_domain_url'] = (string) ($status_response['canonicalDomainUrl'] ?: '');
        }

        if (array_key_exists('installationStatus', $status_response)) {
            $state['installation_status'] = (string) ($status_response['installationStatus'] ?: '');
        }

        if (array_key_exists('warningStatusCode', $status_response)) {
            $state['warning_status_code'] = (string) ($status_response['warningStatusCode'] ?: '');
        }

        if (array_key_exists('lastSessionRegisteredAt', $status_response)) {
            $state['last_session_registered_at'] = (string) ($status_response['lastSessionRegisteredAt'] ?: '');
        }

        if (array_key_exists('trackDataLayer', $status_response)) {
            $state['track_data_layer'] = null === $status_response['trackDataLayer']
                ? false
                : (bool) $status_response['trackDataLayer'];
        }

        if (array_key_exists('sessionsTracked', $status_response)) {
            $state['sessions_tracked'] = null === $status_response['sessionsTracked']
                ? null
                : (int) $status_response['sessionsTracked'];
        }

        update_option(self::OPTION_NAME, $state, false);
    }

    public function updateInstallationTokens(array $token_response)
    {
        $state = $this->readFreshState();
        $state['installation_access_token'] = (string) $token_response['access_token'];
        $state['installation_refresh_token'] = (string) $token_response['refresh_token'];

        update_option(self::OPTION_NAME, $state, false);
    }

    public function clearConnection()
    {
        update_option(self::OPTION_NAME, $this->getDefaults(), false);
    }

    public function setLocalTrackingEnabled($enabled)
    {
        $state = $this->readFreshState();
        $state['local_tracking_enabled'] = (bool) $enabled;

        update_option(self::OPTION_NAME, $state, false);
    }

    public function setTrackDataLayer($enabled)
    {
        $state = $this->readFreshState();
        $state['track_data_layer'] = (bool) $enabled;

        update_option(self::OPTION_NAME, $state, false);
    }

    public function isErrorReportingEnabled()
    {
        return '1' === (string) get_option(self::ERROR_REPORTING_OPTION, '0');
    }

    public function setErrorReportingEnabled($enabled)
    {
        update_option(self::ERROR_REPORTING_OPTION, $enabled ? '1' : '0', false);
    }

    /**
     * Stores the notice the next admin page load shows once.
     *
     * @param string $detail Technical text shown below the message, such as the transport error.
     * @param string $event  The connection event the notice reports (`connected`,
     *                       `connection_lost`), so the page shows it in the status
     *                       summary instead of as a second notice.
     */
    public function flashNotice($type, $message, $detail = '', $event = '')
    {
        set_transient($this->getNoticeTransientKey(), array(
            'type' => (string) $type,
            'message' => (string) $message,
            'detail' => (string) $detail,
            'event' => (string) $event,
        ), MINUTE_IN_SECONDS);
    }

    public function consumeNotice()
    {
        $key = $this->getNoticeTransientKey();
        $notice = get_transient($key);
        delete_transient($key);

        return is_array($notice) ? $notice : null;
    }

    public function storePkceVerifier($state, $verifier)
    {
        set_transient($this->getPkceTransientKey($state), (string) $verifier, 10 * MINUTE_IN_SECONDS);
    }

    public function consumePkceVerifier($state)
    {
        $key = $this->getPkceTransientKey($state);
        $verifier = get_transient($key);
        delete_transient($key);

        return is_string($verifier) && '' !== $verifier ? $verifier : null;
    }

    private function readFreshState()
    {
        wp_cache_delete(self::OPTION_NAME, 'options');
        wp_cache_delete('notoptions', 'options');

        return $this->getState();
    }

    private function hasInstallation(array $state)
    {
        return '' !== $state['installation_id']
            && '' !== $state['installation_access_token']
            && '' !== $state['installation_refresh_token'];
    }

    private function getDefaults()
    {
        return array(
            'connected' => false,
            'installation_id' => '',
            'domain_id' => '',
            'domain_code' => '',
            'canonical_domain_url' => '',
            'track_data_layer' => false,
            'installation_status' => '',
            'warning_status_code' => '',
            'last_session_registered_at' => '',
            'connected_at' => '',
            'last_status_synced_at' => '',
            'local_tracking_enabled' => false,
            'sessions_tracked' => null,
            'installation_access_token' => '',
            'installation_refresh_token' => '',
        );
    }

    private function getNoticeTransientKey()
    {
        return 'monolytics_plugin_notice_' . (int) get_current_user_id();
    }

    private function getPkceTransientKey($state)
    {
        $suffix = preg_replace('/[^A-Za-z0-9._-]/', '', (string) $state);

        return 'monolytics_plugin_pkce_' . $suffix;
    }

    private function getCurrentTimestamp()
    {
        return gmdate('Y-m-d H:i:s') . ' UTC';
    }
}
