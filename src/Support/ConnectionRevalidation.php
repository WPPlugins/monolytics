<?php

namespace MonolyticsWordPress\Support;

use MonolyticsWordPress\Http\ApiRequestException;

final class ConnectionRevalidation
{
    const REFUSED_STATUS_CODES = array(401, 403);

    public static function requiresReconnectFromStatus(array $status_response)
    {
        return empty($status_response['connected']);
    }

    public static function requiresReconnectFromError(\RuntimeException $exception)
    {
        return $exception instanceof ApiRequestException
            && in_array($exception->getStatusCode(), self::REFUSED_STATUS_CODES, true);
    }
}
