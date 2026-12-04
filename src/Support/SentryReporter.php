<?php

namespace MonolyticsWordPress\Support;

use MonolyticsWordPress\StateStore;

final class SentryReporter
{
    const DSN = 'https://5ea0339fd518d3a7ad59e6b89fe90db6@o1358954.ingest.us.sentry.io/4511151529263104';

    private $stateStore;

    public function __construct(?StateStore $state_store = null)
    {
        $this->stateStore = $state_store ?: new StateStore();
    }

    public function captureRuntimeException($event, \RuntimeException $exception, array $context = array())
    {
        try {
            $site_context = SiteContext::detect();
            if (!$this->isReportingEnabled($event, $exception, $context, $site_context)) {
                return false;
            }

            $dsn_parts = $this->parseDsn(self::DSN);
            if (null === $dsn_parts) {
                return false;
            }

            $event_id = $this->generateEventId();

            $payload = wp_json_encode(
                array(
                    'environment' => $this->resolveEnvironment($site_context),
                    'event_id' => $event_id,
                    'extra' => $this->buildExtraPayload($context, $site_context),
                    'exception' => $this->buildExceptionPayload($exception),
                    'level' => 'error',
                    'logger' => 'monolytics-wordpress-plugin',
                    'message' => $exception->getMessage(),
                    'platform' => 'php',
                    'release' => $this->buildRelease(),
                    'tags' => array(
                        'event' => (string) $event,
                        'surface' => 'wordpress-plugin',
                    ),
                    'timestamp' => gmdate('c'),
                )
            );

            if (!is_string($payload) || '' === $payload) {
                return false;
            }

            $response = wp_remote_request(
                $dsn_parts['store_url'],
                array(
                    'blocking' => false,
                    'body' => $payload,
                    'headers' => array(
                        'Content-Type' => 'application/json',
                        'X-Sentry-Auth' => $this->buildAuthHeader($dsn_parts['public_key']),
                    ),
                    'method' => 'POST',
                    'timeout' => 3,
                )
            );

            if (is_wp_error($response)) {
                return false;
            }

            return $event_id;
        } catch (\Throwable $throwable) {
            return false;
        }
    }

    private function isReportingEnabled($event, \RuntimeException $exception, array $context, array $site_context)
    {
        $enabled = !empty($site_context['publicly_connectable']) && $this->stateStore->isErrorReportingEnabled();

        if (function_exists('apply_filters')) {
            $enabled = apply_filters(
                'monolytics_sentry_reporting_enabled',
                $enabled,
                (string) $event,
                $exception,
                $context,
                $site_context
            );
        }

        return (bool) $enabled;
    }

    private function buildExceptionPayload(\RuntimeException $exception)
    {
        return array(
            'values' => array(
                array(
                    'mechanism' => array(
                        'handled' => true,
                        'type' => 'monolytics.runtime_exception',
                    ),
                    'stacktrace' => array(
                        'frames' => $this->buildStacktraceFrames($exception),
                    ),
                    'type' => get_class($exception),
                    'value' => $exception->getMessage(),
                ),
            ),
        );
    }

    private function buildStacktraceFrames(\RuntimeException $exception)
    {
        $frames = array(
            array(
                'file' => $exception->getFile(),
                'function' => '',
                'line' => $exception->getLine(),
            ),
        );

        foreach ($exception->getTrace() as $trace) {
            $frames[] = array(
                'file' => isset($trace['file']) ? (string) $trace['file'] : '',
                'function' => $this->formatTraceFunction($trace),
                'line' => isset($trace['line']) ? (int) $trace['line'] : 0,
            );
        }

        $normalized = array();
        foreach (array_reverse($frames) as $frame) {
            $normalized_frame = $this->buildSentryFrame($frame);
            if (null !== $normalized_frame) {
                $normalized[] = $normalized_frame;
            }
        }

        return $normalized;
    }

    private function buildSentryFrame(array $frame)
    {
        $file = isset($frame['file']) ? (string) $frame['file'] : '';
        $line = isset($frame['line']) ? (int) $frame['line'] : 0;

        if ('' === $file || $line <= 0) {
            return null;
        }

        $sentry_frame = array(
            'abs_path' => $file,
            'filename' => $this->normalizeFrameFilename($file),
            'function' => isset($frame['function']) ? (string) $frame['function'] : '',
            'in_app' => $this->isPluginSourceFile($file),
            'lineno' => $line,
        );

        return array_merge($sentry_frame, $this->buildFrameSourceContext($file, $line));
    }

    private function buildFrameSourceContext($file, $line)
    {
        if (!$this->isPluginSourceFile($file) || !is_readable($file) || $line <= 0) {
            return array();
        }

        $lines = file($file, FILE_IGNORE_NEW_LINES);
        if (!is_array($lines)) {
            return array();
        }

        $index = $line - 1;
        if (!array_key_exists($index, $lines)) {
            return array();
        }

        return array(
            'context_line' => $lines[$index],
            'post_context' => array_slice($lines, $index + 1, 2),
            'pre_context' => array_slice($lines, max(0, $index - 2), min(2, $index)),
        );
    }

    private function formatTraceFunction(array $trace)
    {
        $class = isset($trace['class']) ? (string) $trace['class'] : '';
        $type = isset($trace['type']) ? (string) $trace['type'] : '';
        $function = isset($trace['function']) ? (string) $trace['function'] : '';

        return $class . $type . $function;
    }

    private function normalizeFrameFilename($file)
    {
        $real_file = realpath((string) $file);
        $plugin_root = $this->getPluginRoot();

        if (is_string($real_file) && 0 === strpos($real_file, $plugin_root)) {
            return ltrim(
                str_replace(DIRECTORY_SEPARATOR, '/', substr($real_file, strlen($plugin_root))),
                '/'
            );
        }

        return basename((string) $file);
    }

    private function isPluginSourceFile($file)
    {
        $real_file = realpath((string) $file);

        return is_string($real_file) && 0 === strpos($real_file, $this->getPluginRoot());
    }

    private function getPluginRoot()
    {
        $root = defined('MONOLYTICS_PLUGIN_DIR') ? (string) MONOLYTICS_PLUGIN_DIR : dirname(__DIR__, 2);
        $real_root = realpath($root);

        if (is_string($real_root)) {
            return rtrim($real_root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        }

        return rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    }

    private function buildRelease()
    {
        return 'monolytics-wordpress-plugin-v' . (defined('MONOLYTICS_PLUGIN_VERSION')
            ? (string) MONOLYTICS_PLUGIN_VERSION
            : 'unknown');
    }

    private function buildExtraPayload(array $context, array $site_context)
    {
        return array(
            'context' => $this->normalizeContext($context),
            'pluginVersion' => defined('MONOLYTICS_PLUGIN_VERSION')
                ? (string) MONOLYTICS_PLUGIN_VERSION
                : '',
            'siteHost' => isset($site_context['host']) ? (string) $site_context['host'] : '',
            'siteName' => isset($site_context['site_name']) ? (string) $site_context['site_name'] : '',
            'siteUrl' => isset($site_context['normalized_site_url'])
                ? (string) $site_context['normalized_site_url']
                : '',
        );
    }

    private function normalizeContext(array $context)
    {
        $normalized = array();

        foreach ($context as $key => $value) {
            $normalized[(string) $key] = $this->normalizeContextValue($value);
        }

        return $normalized;
    }

    private function normalizeContextValue($value)
    {
        if (is_scalar($value) || null === $value) {
            return $value;
        }

        $encoded = wp_json_encode($value);

        return is_string($encoded) ? $encoded : '';
    }

    private function resolveEnvironment(array $site_context)
    {
        if (function_exists('apply_filters')) {
            $filtered = $this->normalizeEnvironment(
                apply_filters('monolytics_sentry_environment', '', $site_context)
            );

            if ('' !== $filtered) {
                return $filtered;
            }
        }

        if (!empty($site_context['block_reason'])) {
            return 'development';
        }

        if ($this->isStagingLikeHost(isset($site_context['host']) ? $site_context['host'] : '')) {
            return 'staging';
        }

        return 'production';
    }

    private function generateEventId()
    {
        return bin2hex(random_bytes(16));
    }

    private function buildAuthHeader($public_key)
    {
        return 'Sentry sentry_version=7, sentry_client=monolytics-wordpress-plugin/'
            . (defined('MONOLYTICS_PLUGIN_VERSION') ? (string) MONOLYTICS_PLUGIN_VERSION : 'unknown')
            . ', sentry_key='
            . (string) $public_key;
    }

    private function parseDsn($dsn)
    {
        $parts = wp_parse_url($dsn);
        if (!$parts || empty($parts['scheme']) || empty($parts['host']) || empty($parts['user']) || empty($parts['path'])) {
            return null;
        }

        $segments = array_values(array_filter(explode('/', trim((string) $parts['path'], '/'))));
        if (empty($segments)) {
            return null;
        }

        $project_id = array_pop($segments);
        $prefix = empty($segments) ? '' : '/' . implode('/', $segments);
        $port = empty($parts['port']) ? '' : ':' . (int) $parts['port'];

        return array(
            'public_key' => (string) $parts['user'],
            'store_url' => strtolower((string) $parts['scheme'])
                . '://'
                . (string) $parts['host']
                . $port
                . $prefix
                . '/api/'
                . rawurlencode((string) $project_id)
                . '/store/',
        );
    }

    private function normalizeEnvironment($value)
    {
        $normalized = strtolower(trim((string) $value));

        if (in_array($normalized, array('development', 'staging', 'production'), true)) {
            return $normalized;
        }

        return '';
    }

    private function isStagingLikeHost($host)
    {
        $host = strtolower(trim((string) $host));

        if ('' === $host) {
            return false;
        }

        foreach (array('staging', 'stage', 'stg', 'uat', 'dev', 'sandbox', 'preview', 'preprod') as $marker) {
            if (preg_match('/(^|[.-])' . preg_quote($marker, '/') . '($|[.-])/', $host)) {
                return true;
            }
        }

        return false;
    }
}
