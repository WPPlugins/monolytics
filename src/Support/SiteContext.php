<?php

namespace MonolyticsWordPress\Support;

final class SiteContext
{
    public static function detect()
    {
        $raw_site_url = function_exists('home_url') ? (string) home_url('/') : '';
        $normalized_site_url = self::normalizeSiteUrl($raw_site_url);
        $host = self::extractHost($normalized_site_url);
        $blocked = self::isLocalOnlyHost($host);
        $allow_local_hosts = self::allowLocalHosts();

        return array(
            'site_name' => function_exists('get_bloginfo') ? (string) get_bloginfo('name') : '',
            'raw_site_url' => $raw_site_url,
            'normalized_site_url' => $normalized_site_url,
            'host' => $host,
            'publicly_connectable' => '' !== $normalized_site_url && (!$blocked || $allow_local_hosts),
            'block_reason' => $blocked && !$allow_local_hosts ? 'local_only_host' : '',
        );
    }

    public static function normalizeSiteUrl($url)
    {
        if (!is_string($url) || '' === $url) {
            return '';
        }

        $parts = wp_parse_url($url);

        if (!$parts || empty($parts['scheme']) || empty($parts['host'])) {
            return '';
        }

        $origin = strtolower($parts['scheme']) . '://' . strtolower($parts['host']);

        if (!empty($parts['port'])) {
            $origin .= ':' . (int) $parts['port'];
        }

        return $origin;
    }

    public static function extractHost($url)
    {
        if (!is_string($url) || '' === $url) {
            return '';
        }

        $parts = wp_parse_url($url);

        return !empty($parts['host']) ? strtolower((string) $parts['host']) : '';
    }

    public static function isLocalOnlyHost($host)
    {
        $host = strtolower((string) $host);

        if ('' === $host) {
            return true;
        }

        if ('localhost' === $host || '::1' === $host || substr($host, -10) === '.localhost') {
            return true;
        }

        foreach (array('.local', '.test', '.invalid', '.example') as $suffix) {
            if (substr($host, -strlen($suffix)) === $suffix) {
                return true;
            }
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return false === filter_var(
                $host,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
            );
        }

        return false;
    }

    private static function allowLocalHosts()
    {
        $enabled = defined('MONOLYTICS_ALLOW_LOCAL_HOSTS') && constant('MONOLYTICS_ALLOW_LOCAL_HOSTS');

        if (function_exists('apply_filters')) {
            $enabled = apply_filters('monolytics_allow_local_hosts', $enabled);
        }

        return (bool) $enabled;
    }
}
