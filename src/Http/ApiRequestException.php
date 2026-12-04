<?php

namespace MonolyticsWordPress\Http;

final class ApiRequestException extends \RuntimeException
{
    private $statusCode;

    public function __construct($message, $status_code)
    {
        parent::__construct((string) $message);
        $this->statusCode = (int) $status_code;
    }

    public function getStatusCode()
    {
        return $this->statusCode;
    }
}
