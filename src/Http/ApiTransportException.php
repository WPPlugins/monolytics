<?php

namespace MonolyticsWordPress\Http;

/**
 * A Monolytics API request that got no HTTP response: WordPress could not
 * reach the API host (DNS, refused connection, timeout, TLS failure).
 */
final class ApiTransportException extends \RuntimeException
{
}
