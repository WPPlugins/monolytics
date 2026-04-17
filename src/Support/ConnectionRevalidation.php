<?php

namespace MonolyticsWordPress\Support;

final class ConnectionRevalidation
{
    public static function requiresReconnectFromStatus(array $status_response)
    {
        return empty($status_response['connected']);
    }

    public static function requiresReconnectFromError($message)
    {
        $normalized_message = strtolower((string) $message);
        $reconnect_markers = array(
            'reconnect the plugin',
            'status 401',
            'status 403',
            'unauthorized',
            'forbidden',
            'invalid access token',
            'invalid external access token',
            'invalid wordpress installation access token',
            'revoked',
            'no longer valid',
        );

        foreach ($reconnect_markers as $marker) {
            if (false !== strpos($normalized_message, $marker)) {
                return true;
            }
        }

        return false;
    }
}
