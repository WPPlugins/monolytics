<?php

namespace MonolyticsWordPress\Http;

use MonolyticsWordPress\StateStore;

final class ApiClient
{
    const CLIENT_ID = 'wordpress-plugin';

    private $stateStore;

    public function __construct(StateStore $state_store)
    {
        $this->stateStore = $state_store;
    }

    public function buildAuthorizeUrl($callback_url, $state, $code_challenge, $consumer_context = null)
    {
        $query = array(
            'client_id' => self::CLIENT_ID,
            'redirect_uri' => $callback_url,
            'state' => $state,
            'code_challenge' => $code_challenge,
            'code_challenge_method' => 'S256',
            'scope' => 'wordpress.install wordpress.status.read wordpress.settings.write',
        );

        if (is_string($consumer_context) && '' !== $consumer_context) {
            $query['consumer_context'] = $consumer_context;
        }

        return $this->getAuthBaseUrl() . '/auth/external/authorize?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    public function createAuthorizationBinding($callback_url, $proof_url, array $site_context)
    {
        return $this->requestJson(
            'POST',
            '/auth/external/wordpress/authorization-binding',
            array(
                'callbackUrl' => (string) $callback_url,
                'normalizedSiteUrl' => (string) $site_context['normalized_site_url'],
                'proofUrl' => (string) $proof_url,
            ),
            null,
            array(200)
        );
    }

    public function exchangeAuthorizationCode($code, $code_verifier, $callback_url)
    {
        return $this->requestJson(
            'POST',
            '/auth/external/token',
            array(
                'client_id' => self::CLIENT_ID,
                'code' => (string) $code,
                'code_verifier' => (string) $code_verifier,
                'redirect_uri' => (string) $callback_url,
            ),
            null,
            array(200)
        );
    }

    public function bootstrapInstallation($grant_access_token, array $site_context, $plugin_version)
    {
        return $this->requestJson(
            'POST',
            '/auth/external/wordpress/installations',
            array(
                'normalizedSiteUrl' => (string) $site_context['normalized_site_url'],
                'siteName' => (string) $site_context['site_name'],
                'pluginVersion' => (string) $plugin_version,
            ),
            (string) $grant_access_token,
            array(201)
        );
    }

    public function fetchInstallationStatus($installation_id)
    {
        return $this->requestWithInstallationSession(
            'GET',
            '/auth/external/wordpress/installations/' . rawurlencode((string) $installation_id) . '/status',
            null,
            array(200)
        );
    }

    public function updateTrackDataLayer($installation_id, $enabled)
    {
        $this->requestWithInstallationSession(
            'PATCH',
            '/auth/external/wordpress/installations/' . rawurlencode((string) $installation_id) . '/track-data-layer',
            array('trackDataLayer' => (bool) $enabled),
            array(204)
        );
    }

    public function getOpenMonolyticsUrl()
    {
        $state = $this->stateStore->getState();
        $query = array_filter(array(
            'domainId' => !empty($state['domain_id']) ? (string) $state['domain_id'] : null,
        ));
        $url = $this->getAppBaseUrl() . '/#/cabinet/settings/domains';

        if (empty($query)) {
            return $url;
        }

        return $url . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    public function getTrackerScriptUrl()
    {
        return $this->getStaticBaseUrl() . '/tracker.js';
    }

    public function getAllowedRedirectHosts()
    {
        return array_values(
            array_filter(
                array_unique(
                    array(
                        $this->extractHostFromUrl($this->getApiBaseUrl()),
                        $this->extractHostFromUrl($this->getAppBaseUrl()),
                        $this->extractHostFromUrl($this->getAuthBaseUrl()),
                    )
                )
            )
        );
    }

    private function requestWithInstallationSession($method, $path, $body, array $expected_statuses)
    {
        $state = $this->stateStore->getState();

        if (empty($state['installation_access_token']) || empty($state['installation_refresh_token'])) {
            throw new \RuntimeException('WordPress installation session is missing. Reconnect the plugin.');
        }

        $response = $this->performRequest(
            $method,
            $path,
            $body,
            (string) $state['installation_access_token']
        );

        if (401 === $response['status_code']) {
            $tokens = $this->refreshInstallationTokens((string) $state['installation_refresh_token']);
            $this->stateStore->updateInstallationTokens($tokens);

            $response = $this->performRequest(
                $method,
                $path,
                $body,
                (string) $tokens['access_token']
            );
        }

        return $this->decodeSuccessfulResponse($response, $expected_statuses);
    }

    private function refreshInstallationTokens($refresh_token)
    {
        return $this->requestJson(
            'POST',
            '/auth/external/refresh',
            array(
                'client_id' => self::CLIENT_ID,
                'refresh_token' => (string) $refresh_token,
            ),
            null,
            array(200)
        );
    }

    private function requestJson($method, $path, $body, $bearer_token, array $expected_statuses)
    {
        $response = $this->performRequest($method, $path, $body, $bearer_token);

        return $this->decodeSuccessfulResponse($response, $expected_statuses);
    }

    private function performRequest($method, $path, $body, $bearer_token)
    {
        $headers = array(
            'Accept' => 'application/json',
        );

        $args = array(
            'method' => (string) $method,
            'timeout' => 15,
            'headers' => $headers,
        );

        if (null !== $bearer_token && '' !== $bearer_token) {
            $args['headers']['Authorization'] = 'Bearer ' . $bearer_token;
        }

        if (null !== $body) {
            $args['headers']['Content-Type'] = 'application/json';
            $args['body'] = wp_json_encode($body);
        }

        $response = wp_remote_request($this->getApiBaseUrl() . $path, $args);

        if (is_wp_error($response)) {
            // phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are not rendered here and are escaped at the admin UI boundary.
            throw new \RuntimeException(
                sanitize_text_field($response->get_error_message())
            );
            // phpcs:enable
        }

        return array(
            'status_code' => (int) wp_remote_retrieve_response_code($response),
            'body' => (string) wp_remote_retrieve_body($response),
        );
    }

    private function decodeSuccessfulResponse(array $response, array $expected_statuses)
    {
        if (!in_array($response['status_code'], $expected_statuses, true)) {
            // phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are not rendered here and are escaped at the admin UI boundary.
            throw new \RuntimeException(
                sanitize_text_field($this->extractErrorMessage($response))
            );
            // phpcs:enable
        }

        if (204 === $response['status_code'] || '' === $response['body']) {
            return array();
        }

        $decoded = json_decode($response['body'], true);

        if (!is_array($decoded)) {
            throw new \RuntimeException('Monolytics API returned an invalid JSON payload.');
        }

        return $decoded;
    }

    private function extractErrorMessage(array $response)
    {
        $decoded = json_decode($response['body'], true);

        if (is_array($decoded)) {
            foreach (array('message', 'error', 'details') as $key) {
                if (!empty($decoded[$key]) && is_string($decoded[$key])) {
                    return $decoded[$key];
                }
            }
        }

        if ('' !== trim($response['body'])) {
            return trim($response['body']);
        }

        return 'Monolytics API request failed with status ' . (int) $response['status_code'] . '.';
    }

    private function getApiBaseUrl()
    {
        return $this->resolveBaseUrl(
            'MONOLYTICS_API_BASE_URL',
            'https://api.monolytics.app',
            'monolytics_api_base_url'
        );
    }

    private function getAppBaseUrl()
    {
        return $this->resolveBaseUrl(
            'MONOLYTICS_APP_BASE_URL',
            'https://cloud.monolytics.app',
            'monolytics_app_base_url'
        );
    }

    private function getStaticBaseUrl()
    {
        return $this->resolveBaseUrl(
            'MONOLYTICS_STATIC_BASE_URL',
            'https://cloud.monolytics.app',
            'monolytics_static_base_url'
        );
    }

    private function getAuthBaseUrl()
    {
        return $this->resolveBaseUrl(
            'MONOLYTICS_AUTH_BASE_URL',
            $this->getApiBaseUrl(),
            'monolytics_auth_base_url'
        );
    }

    private function resolveBaseUrl($constant_name, $default, $filter_name)
    {
        $value = defined($constant_name) ? constant($constant_name) : $default;

        if (function_exists('apply_filters')) {
            switch ($filter_name) {
                case 'monolytics_api_base_url':
                    $value = apply_filters('monolytics_api_base_url', $value);
                    break;
                case 'monolytics_app_base_url':
                    $value = apply_filters('monolytics_app_base_url', $value);
                    break;
                case 'monolytics_static_base_url':
                    $value = apply_filters('monolytics_static_base_url', $value);
                    break;
                case 'monolytics_auth_base_url':
                    $value = apply_filters('monolytics_auth_base_url', $value);
                    break;
            }
        }

        return rtrim((string) $value, '/');
    }

    private function extractHostFromUrl($url)
    {
        $parts = wp_parse_url((string) $url);

        return !empty($parts['host']) ? strtolower((string) $parts['host']) : '';
    }
}
