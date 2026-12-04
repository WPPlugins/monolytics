<?php

namespace MonolyticsWordPress;

defined('ABSPATH') || exit;

use MonolyticsWordPress\Admin\AdminPage;
use MonolyticsWordPress\Admin\PrivacyPolicy;
use MonolyticsWordPress\Http\ApiClient;
use MonolyticsWordPress\Http\ApiTransportException;
use MonolyticsWordPress\Support\ConnectionRevalidation;
use MonolyticsWordPress\Support\Pkce;
use MonolyticsWordPress\Support\SentryReporter;
use MonolyticsWordPress\Support\SiteContext;

final class Plugin
{
    const ADMIN_PAGE_SLUG = 'monolytics';
    const AUTH_CALLBACK_PAGE_SLUG = 'monolytics-auth-callback';
    const TRACKER_SCRIPT_HANDLE = 'monolytics-tracker';

    /**
     * The Monolytics mark (rounded tile and peak) as an outline admin menu icon.
     *
     * It follows the WordPress 7.2 core menu icons: a 24-unit grid with
     * 1.5-unit lines. The viewBox crops it to the 20 units WordPress shows a
     * data URI icon at, so the lines keep their core weight. WordPress repaints
     * only `fill` in menu SVGs for the admin colour scheme, so every line is a
     * filled even-odd ring rather than a stroke. The fill is the default
     * scheme's icon colour, shown until WordPress repaints it.
     */
    const ADMIN_MENU_ICON_SVG = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="2 2 20 20"><path fill="#a7aaad" fill-rule="evenodd" d="M8.75 4H15.25A4.75 4.75 0 0 1 20 8.75V15.25A4.75 4.75 0 0 1 15.25 20H8.75A4.75 4.75 0 0 1 4 15.25V8.75A4.75 4.75 0 0 1 8.75 4ZM8.75 5.5A3.25 3.25 0 0 0 5.5 8.75V15.25A3.25 3.25 0 0 0 8.75 18.5H15.25A3.25 3.25 0 0 0 18.5 15.25V8.75A3.25 3.25 0 0 0 15.25 5.5ZM12 7.35L12.15 7.36L12.35 7.44L12.48 7.52L12.62 7.68L17.12 14.97L17.22 15.17L17.25 15.39L17.19 15.68L17.12 15.81L16.98 15.97L16.71 16.14L16.24 16.39L15.49 16.71L14.69 16.96L13.83 17.15L12.93 17.27L12 17.31L11.07 17.27L10.17 17.15L9.31 16.96L8.51 16.71L7.76 16.39L7.29 16.14L7.02 15.97L6.84 15.74L6.78 15.61L6.75 15.39L6.78 15.17L6.88 14.97L11.38 7.68L11.47 7.57L11.65 7.44L11.78 7.38ZM12 9.53L15.44 15.1L14.62 15.42L13.74 15.64L12.8 15.78L12 15.81L11.2 15.78L10.26 15.64L9.38 15.42L8.56 15.1Z"/></svg>';

    private static $instance;

    private $pluginFile;
    private $stateStore;
    private $apiClient;
    private $adminPage;
    private $sentryReporter;

    private function __construct(
        $plugin_file,
        StateStore $state_store,
        ApiClient $api_client,
        AdminPage $admin_page,
        ?SentryReporter $sentry_reporter = null
    ) {
        $this->pluginFile = $plugin_file;
        $this->stateStore = $state_store;
        $this->apiClient = $api_client;
        $this->adminPage = $admin_page;
        $this->sentryReporter = $sentry_reporter ?: new SentryReporter($state_store);
    }

    public static function boot($plugin_file)
    {
        if (self::$instance instanceof self) {
            return self::$instance;
        }

        $state_store = new StateStore();
        self::$instance = new self(
            $plugin_file,
            $state_store,
            new ApiClient($state_store),
            new AdminPage(),
            new SentryReporter($state_store)
        );

        register_activation_hook($plugin_file, array(__CLASS__, 'activate'));
        self::$instance->registerHooks();

        return self::$instance;
    }

    public static function activate()
    {
        update_option(StateStore::ACTIVATION_REDIRECT_OPTION, '1', false);
    }

    public function registerHooks()
    {
        add_action('admin_init', array($this, 'handleAdminInit'));
        add_action('admin_init', array($this, 'registerPrivacyPolicyContent'));
        add_action('admin_menu', array($this, 'registerAdminPages'));
        add_action('rest_api_init', array($this, 'registerRestRoutes'));
        add_action('admin_post_monolytics_start_auth', array($this, 'handleStartAuth'));
        add_action('admin_post_monolytics_disconnect', array($this, 'handleDisconnect'));
        add_action('admin_post_monolytics_update_track_data_layer', array($this, 'handleTrackDataLayerUpdate'));
        add_action('admin_post_monolytics_update_error_reporting', array($this, 'handleErrorReportingUpdate'));
        add_action('wp_enqueue_scripts', array($this, 'injectTrackerScript'));
        add_filter(
            'plugin_action_links_' . plugin_basename($this->pluginFile),
            array($this, 'addPluginActionLinks')
        );
        add_filter('allowed_redirect_hosts', array($this, 'addAllowedRedirectHosts'));
    }

    public function registerAdminPages()
    {
        add_menu_page(
            __('Monolytics', 'monolytics'),
            __('Monolytics', 'monolytics'),
            'manage_options',
            self::ADMIN_PAGE_SLUG,
            array($this, 'renderMainPage'),
            self::adminMenuIcon()
        );

        add_submenu_page(
            null,
            __('Monolytics Auth Callback', 'monolytics'),
            __('Monolytics Auth Callback', 'monolytics'),
            'manage_options',
            self::AUTH_CALLBACK_PAGE_SLUG,
            array($this, 'renderAuthCallbackPage')
        );
    }

    public static function adminMenuIcon()
    {
        return 'data:image/svg+xml;base64,' . base64_encode(self::ADMIN_MENU_ICON_SVG);
    }

    public function handleAdminInit()
    {
        $this->handleActivationRedirect();

        if ($this->isAuthCallbackRequest()) {
            $this->processAuthCallback();
        }
    }

    public function handleStartAuth()
    {
        $this->assertAuthorizedAction('monolytics_start_auth');

        $site_context = SiteContext::detect();
        if (!$site_context['publicly_connectable']) {
            $this->stateStore->flashNotice(
                'error',
                'Monolytics connect is blocked for local-only hosts. Use a publicly reachable site origin to continue.'
            );
            $this->redirectToAdminPage();
        }

        try {
            $binding = $this->apiClient->createAuthorizationBinding(
                $this->getAuthCallbackUrl(),
                $this->getAuthProofUrl(),
                $site_context
            );
        } catch (\RuntimeException $exception) {
            $this->logDebugException(
                'start_auth.authorization_binding',
                $exception,
                array(
                    'site_host' => isset($site_context['host']) ? (string) $site_context['host'] : '',
                )
            );
            $this->flashConnectFailure($exception);
            $this->redirectToAdminPage();
        }

        $pair = Pkce::createPair();
        $this->stateStore->storePkceVerifier($pair['state'], $pair['verifier']);

        wp_safe_redirect(
            $this->apiClient->buildAuthorizeUrl(
                $this->getAuthCallbackUrl(),
                $pair['state'],
                $pair['challenge'],
                isset($binding['consumerContext']) ? (string) $binding['consumerContext'] : ''
            )
        );
        exit;
    }

    public function registerRestRoutes()
    {
        register_rest_route(
            'monolytics/v1',
            '/auth-proof',
            array(
                'methods' => 'GET',
                'permission_callback' => array($this, 'allowPublicRestAccess'),
                'callback' => array($this, 'handleAuthProof'),
            )
        );
    }

    public function allowPublicRestAccess()
    {
        return true;
    }

    public function handleAuthProof($request = null)
    {
        $challenge = '';
        if (is_object($request) && method_exists($request, 'get_param')) {
            $challenge = (string) $request->get_param('challenge');
        }

        return array(
            'provider' => 'monolytics-wordpress-plugin',
            'challenge' => $challenge,
            'callbackUrl' => $this->getAuthCallbackUrl(),
            'normalizedSiteUrl' => SiteContext::detect()['normalized_site_url'],
        );
    }

    public function handleTrackDataLayerUpdate()
    {
        $this->assertAuthorizedAction('monolytics_update_track_data_layer');

        $state = $this->stateStore->getState();
        if (empty($state['installation_id'])) {
            $this->stateStore->flashNotice('error', 'No Monolytics installation is connected yet.');
            $this->redirectToAdminPage();
        }

        $track_data_layer = $this->isTrackDataLayerRequested();

        try {
            $this->apiClient->updateTrackDataLayer($state['installation_id'], $track_data_layer);
            $this->stateStore->setTrackDataLayer($track_data_layer);
            $this->stateStore->flashNotice('success', 'Monolytics settings updated.');
        } catch (\RuntimeException $exception) {
            if (ConnectionRevalidation::requiresReconnectFromError($exception)) {
                $this->disconnectForReconnect();
                $this->redirectToAdminPage();
            }

            $this->logDebugException(
                'analytics_settings.update_track_data_layer',
                $exception,
                array(
                    'installation_id' => (string) $state['installation_id'],
                )
            );
            $this->stateStore->flashNotice('error', $exception->getMessage());
        }

        $this->redirectToAdminPage();
    }

    public function handleErrorReportingUpdate()
    {
        $this->assertAuthorizedAction('monolytics_update_error_reporting');

        $this->stateStore->setErrorReportingEnabled($this->isErrorReportingRequested());
        $this->stateStore->flashNotice('success', 'Monolytics settings updated.');
        $this->redirectToAdminPage();
    }

    public function handleDisconnect()
    {
        $this->assertAuthorizedAction('monolytics_disconnect');

        $state = $this->stateStore->getState();
        if (empty($state['connected']) && empty($state['installation_id'])) {
            $this->stateStore->flashNotice('success', 'Monolytics is already disconnected.');
            $this->redirectToAdminPage();
        }

        if (!empty($state['installation_refresh_token'])) {
            try {
                $this->apiClient->revokeRefreshToken($state['installation_refresh_token']);
            } catch (\RuntimeException $exception) {
                $this->logDebugException(
                    'disconnect.revoke',
                    $exception,
                    array(
                        'installation_id' => (string) $state['installation_id'],
                    )
                );
            }
        }

        $this->stateStore->clearConnection();
        $this->stateStore->flashNotice('success', 'Monolytics disconnected.');
        $this->redirectToAdminPage();
    }

    public function renderMainPage()
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to manage Monolytics.', 'monolytics'));
        }

        $state = $this->refreshConnectionStateForAdminPage();

        $this->adminPage->render(
            $state,
            SiteContext::detect(),
            array(
                'action_url' => admin_url('admin-post.php'),
                'admin_page_url' => $this->getAdminPageUrl(),
                'open_monolytics_url' => $this->apiClient->getOpenMonolyticsUrl(),
                'visits_url' => $this->apiClient->getVisitsUrl(),
            ),
            $this->stateStore->consumeNotice(),
            $this->stateStore->isErrorReportingEnabled()
        );
    }

    public function renderAuthCallbackPage()
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to manage Monolytics.', 'monolytics'));
        }

        $this->adminPage->renderAuthCallbackFallback();
    }

    public function injectTrackerScript()
    {
        $state = $this->stateStore->getState();

        if (
            is_admin() ||
            empty($state['connected']) ||
            empty($state['local_tracking_enabled']) ||
            empty($state['domain_code'])
        ) {
            return;
        }

        wp_enqueue_script(
            self::TRACKER_SCRIPT_HANDLE,
            $this->apiClient->getTrackerScriptUrl(),
            array(),
            MONOLYTICS_PLUGIN_VERSION,
            array('strategy' => 'async')
        );

        wp_add_inline_script(
            self::TRACKER_SCRIPT_HANDLE,
            $this->getTrackerBootstrapScript((string) $state['domain_code']),
            'before'
        );
    }

    public function addPluginActionLinks($links)
    {
        $settings_link = '<a href="' . esc_url($this->getAdminPageUrl()) . '">' .
            esc_html__('Settings', 'monolytics') .
            '</a>';

        array_unshift($links, $settings_link);

        return $links;
    }

    public function registerPrivacyPolicyContent()
    {
        if (!function_exists('wp_add_privacy_policy_content')) {
            return;
        }

        wp_add_privacy_policy_content(
            __('Monolytics', 'monolytics'),
            wp_kses_post(wpautop(PrivacyPolicy::getSuggestedContent(), false))
        );
    }

    public function addAllowedRedirectHosts($hosts)
    {
        return array_values(
            array_unique(
                array_merge($hosts, $this->apiClient->getAllowedRedirectHosts())
            )
        );
    }

    private function processAuthCallback()
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to manage Monolytics.', 'monolytics'));
        }

        $code = $this->getOauthCallbackParam('code');
        $state = $this->getOauthCallbackParam('state');
        // "Cancel" on the Monolytics connect screen returns error=access_denied
        // with the state the plugin sent, and no code.
        $cancelled = 'access_denied' === $this->getOauthCallbackParam('error');

        if ('' === $state || ('' === $code && !$cancelled)) {
            $this->stateStore->flashNotice('error', 'Monolytics callback did not include the expected code and state.');
            $this->redirectToAdminPage();
        }

        // The verifier is one-time: a cancel uses it up as a connect does, and
        // an unknown state gets the same notice whether cancelled or not.
        $code_verifier = $this->stateStore->consumePkceVerifier($state);
        if (null === $code_verifier) {
            $this->stateStore->flashNotice('error', 'The Monolytics authorization state expired. Start the connection again.');
            $this->redirectToAdminPage();
        }

        if ($cancelled) {
            $this->stateStore->flashNotice(
                'info',
                __('The Monolytics connection was cancelled. To connect this site, click Connect Monolytics again.', 'monolytics')
            );
            $this->redirectToAdminPage();
        }

        $site_context = SiteContext::detect();

        try {
            $grant_tokens = $this->apiClient->exchangeAuthorizationCode(
                $code,
                $code_verifier,
                $this->getAuthCallbackUrl()
            );

            $bootstrap_response = $this->apiClient->bootstrapInstallation(
                $grant_tokens['access_token'],
                $site_context,
                MONOLYTICS_PLUGIN_VERSION
            );

            $this->stateStore->saveConnection($bootstrap_response);

            try {
                $status = $this->apiClient->fetchInstallationStatus($bootstrap_response['installationId']);
                $this->stateStore->applyRemoteStatus($status);
            } catch (\RuntimeException $exception) {
                $this->logDebugException(
                    'auth_callback.initial_status_refresh',
                    $exception,
                    array(
                        'installation_id' => isset($bootstrap_response['installationId'])
                            ? (string) $bootstrap_response['installationId']
                            : '',
                    )
                );
                $this->stateStore->flashNotice(
                    'success',
                    'Monolytics connected, but the first remote status refresh still needs attention: ' . $exception->getMessage()
                );
                $this->redirectToAdminPage();
            }

            $this->stateStore->flashNotice(
                'success',
                __('Monolytics connected successfully.', 'monolytics'),
                '',
                'connected'
            );
        } catch (\RuntimeException $exception) {
            $this->logDebugException(
                'auth_callback.connect',
                $exception,
                array(
                    'callback_page' => self::AUTH_CALLBACK_PAGE_SLUG,
                )
            );
            $this->flashConnectFailure($exception);
        }

        $this->redirectToAdminPage();
    }

    private function handleActivationRedirect()
    {
        if ('1' !== get_option(StateStore::ACTIVATION_REDIRECT_OPTION)) {
            return;
        }

        // WP-CLI 3.0 runs admin_init for commands such as `wp plugin install`; a redirect there
        // ends the command silently, so the flag waits for the first browser visit instead.
        if (defined('WP_CLI') && WP_CLI) {
            return;
        }

        delete_option(StateStore::ACTIVATION_REDIRECT_OPTION);

        if (!current_user_can('manage_options')) {
            return;
        }

        if ($this->hasQueryFlag('activate-multi')) {
            return;
        }

        wp_safe_redirect($this->getAdminPageUrl());
        exit;
    }

    private function refreshConnectionStateForAdminPage()
    {
        $state = $this->stateStore->persistNormalizedState();

        if (empty($state['connected']) || empty($state['installation_id'])) {
            return $state;
        }

        try {
            $status = $this->apiClient->fetchInstallationStatus($state['installation_id']);
        } catch (\RuntimeException $exception) {
            if (ConnectionRevalidation::requiresReconnectFromError($exception)) {
                return $this->disconnectForReconnect();
            }

            $this->logDebugException(
                'admin_page.status_refresh',
                $exception,
                array(
                    'installation_id' => (string) $state['installation_id'],
                )
            );

            return $state;
        }

        if (!ConnectionRevalidation::requiresReconnectFromStatus($status)) {
            $this->stateStore->applyRemoteStatus($status);
            return $this->stateStore->getState();
        }

        return $this->disconnectForReconnect();
    }

    private function getAdminPageUrl()
    {
        return admin_url('admin.php?page=' . self::ADMIN_PAGE_SLUG);
    }

    private function getAuthCallbackUrl()
    {
        $default = admin_url('admin.php?page=' . self::AUTH_CALLBACK_PAGE_SLUG);
        $url = defined('MONOLYTICS_AUTH_CALLBACK_URL') ? constant('MONOLYTICS_AUTH_CALLBACK_URL') : $default;

        if (function_exists('apply_filters')) {
            $url = apply_filters('monolytics_auth_callback_url', $url, $default);
        }

        return (string) $url;
    }

    private function getAuthProofUrl()
    {
        $default = $this->buildDefaultAuthProofUrl();
        $url = function_exists('get_rest_url')
            ? get_rest_url(null, 'monolytics/v1/auth-proof')
            : $default;

        if (function_exists('apply_filters')) {
            $url = apply_filters('monolytics_auth_proof_url', $url, $default);
        }

        return (string) $url;
    }

    private function isAuthCallbackRequest()
    {
        $page = $this->getQueryKey('page');

        return self::AUTH_CALLBACK_PAGE_SLUG === $page;
    }

    private function assertAuthorizedAction($action_name)
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to manage Monolytics.', 'monolytics'));
        }

        check_admin_referer($action_name);
    }

    private function redirectToAdminPage()
    {
        wp_safe_redirect($this->getAdminPageUrl());
        exit;
    }

    private function buildDefaultAuthProofUrl()
    {
        $site_context = SiteContext::detect();
        $base = rtrim((string) $site_context['normalized_site_url'], '/');

        return $base . '/wp-json/monolytics/v1/auth-proof';
    }

    private function disconnectForReconnect()
    {
        $this->stateStore->clearConnection();
        $this->stateStore->flashNotice(
            'error',
            __('The Monolytics connection is no longer active. Connect Monolytics again.', 'monolytics'),
            '',
            'connection_lost'
        );

        return $this->stateStore->getState();
    }

    /**
     * Explains a failed connect attempt in plain words and keeps the technical
     * error only as the notice's detail.
     */
    private function flashConnectFailure(\RuntimeException $exception)
    {
        if ($exception instanceof ApiTransportException) {
            $message = __('This site could not reach Monolytics, so the connection was not finished. Your hosting may block outgoing connections, or Monolytics may be briefly unavailable. Select Connect Monolytics to try again in a few minutes. If it keeps failing, ask your hosting provider to allow outgoing HTTPS requests from this site.', 'monolytics');
        } else {
            $message = __('Monolytics could not finish connecting this site. Select Connect Monolytics to try again. If it fails again, the technical details below say why.', 'monolytics');
        }

        $this->stateStore->flashNotice('error', $message, $exception->getMessage());
    }

    private function getTrackerBootstrapScript($domain_code)
    {
        return implode(
            "\n",
            array(
                'window.monolytics = window.monolytics || function () {',
                '    (window.monolytics.q = window.monolytics.q || []).push(arguments);',
                '};',
                'window._monolyticsSettings = {domainCode: ' . wp_json_encode((string) $domain_code) . '};',
            )
        );
    }

    private function logDebugException($event, \RuntimeException $exception, array $context = array())
    {
        $this->sentryReporter->captureRuntimeException($event, $exception, $context);

        if (!$this->isDebugLoggingEnabled()) {
            return;
        }

        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Debug logging is gated behind explicit debug configuration and aids reviewer triage.
        error_log(
            '[Monolytics] '
            . (string) $event
            . ' '
            . wp_json_encode(
                array(
                    'message' => $exception->getMessage(),
                    'context' => $context,
                )
            )
        );
    }

    private function getOauthCallbackParam($key)
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- OAuth callback parameters are read-only routing inputs returned by the trusted auth provider and sanitized immediately below.
        $value = isset($_GET[$key]) ? wp_unslash($_GET[$key]) : '';
        // phpcs:enable

        return is_string($value) ? sanitize_text_field($value) : '';
    }

    private function getQueryKey($key)
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Query-string routing values are read-only and sanitized immediately below.
        $value = isset($_GET[$key]) ? wp_unslash($_GET[$key]) : '';
        // phpcs:enable

        return is_string($value) ? sanitize_key($value) : '';
    }

    private function hasQueryFlag($key)
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- This only checks for the presence of a routing flag and does not mutate state.
        $present = isset($_GET[$key]);
        // phpcs:enable

        return (bool) $present;
    }

    private function isTrackDataLayerRequested()
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verification already happens in assertAuthorizedAction() before reading this form field.
        $value = isset($_POST['track_data_layer']) ? wp_unslash($_POST['track_data_layer']) : '';
        // phpcs:enable

        return '' !== (string) $value;
    }

    private function isErrorReportingRequested()
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verification already happens in assertAuthorizedAction() before reading this form field.
        $value = isset($_POST['error_reporting']) ? wp_unslash($_POST['error_reporting']) : '';
        // phpcs:enable

        return '' !== (string) $value;
    }

    private function isDebugLoggingEnabled()
    {
        $enabled = defined('WP_DEBUG_LOG') && WP_DEBUG_LOG;

        if (function_exists('apply_filters')) {
            $enabled = apply_filters('monolytics_debug_logging_enabled', $enabled);
        }

        return (bool) $enabled;
    }
}
