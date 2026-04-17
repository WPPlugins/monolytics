<?php

namespace MonolyticsWordPress;

defined('ABSPATH') || exit;

use MonolyticsWordPress\Admin\AdminPage;
use MonolyticsWordPress\Admin\PrivacyPolicy;
use MonolyticsWordPress\Http\ApiClient;
use MonolyticsWordPress\Support\ConnectionRevalidation;
use MonolyticsWordPress\Support\Pkce;
use MonolyticsWordPress\Support\SentryReporter;
use MonolyticsWordPress\Support\SiteContext;

final class Plugin
{
    const ADMIN_PAGE_SLUG = 'monolytics';
    const AUTH_CALLBACK_PAGE_SLUG = 'monolytics-auth-callback';
    const TRACKER_SCRIPT_HANDLE = 'monolytics-tracker';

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
        $this->sentryReporter = $sentry_reporter ?: new SentryReporter();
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
            new SentryReporter()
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
            'dashicons-chart-area'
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
            $this->stateStore->flashNotice('error', $exception->getMessage());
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

    public function handleDisconnect()
    {
        $this->assertAuthorizedAction('monolytics_disconnect');

        $state = $this->stateStore->getState();
        if (empty($state['connected']) && empty($state['installation_id'])) {
            $this->stateStore->flashNotice('success', 'Monolytics is already disconnected.');
            $this->redirectToAdminPage();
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
            ),
            $this->stateStore->consumeNotice()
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

        if ('' === $code || '' === $state) {
            $this->stateStore->flashNotice('error', 'Monolytics callback did not include the expected code and state.');
            $this->redirectToAdminPage();
        }

        $code_verifier = $this->stateStore->consumePkceVerifier($state);
        if (null === $code_verifier) {
            $this->stateStore->flashNotice('error', 'The Monolytics authorization state expired. Start the connection again.');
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

            $this->stateStore->flashNotice('success', 'Monolytics connected successfully.');
        } catch (\RuntimeException $exception) {
            $this->logDebugException(
                'auth_callback.connect',
                $exception,
                array(
                    'callback_page' => self::AUTH_CALLBACK_PAGE_SLUG,
                )
            );
            $this->stateStore->flashNotice('error', $exception->getMessage());
        }

        $this->redirectToAdminPage();
    }

    private function handleActivationRedirect()
    {
        if ('1' !== get_option(StateStore::ACTIVATION_REDIRECT_OPTION)) {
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
            $this->logDebugException(
                'admin_page.status_refresh',
                $exception,
                array(
                    'installation_id' => (string) $state['installation_id'],
                )
            );
            if (!$this->shouldReconnectAfterStatusError($exception)) {
                return $state;
            }

            return $this->disconnectForReconnect();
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

    private function shouldReconnectAfterStatusError(\RuntimeException $exception)
    {
        return ConnectionRevalidation::requiresReconnectFromError($exception->getMessage());
    }

    private function disconnectForReconnect()
    {
        $this->stateStore->clearConnection();
        $this->stateStore->flashNotice(
            'error',
            'The Monolytics connection is no longer active. Connect Monolytics again.'
        );

        return $this->stateStore->getState();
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

    private function isDebugLoggingEnabled()
    {
        $enabled = defined('WP_DEBUG_LOG') && WP_DEBUG_LOG;

        if (function_exists('apply_filters')) {
            $enabled = apply_filters('monolytics_debug_logging_enabled', $enabled);
        }

        return (bool) $enabled;
    }
}
