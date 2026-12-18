<?php

namespace App;

/**
 * HTTP error that the router turns into a JSON response.
 */
class HttpException extends \RuntimeException
{
    public $status;
    public $errorCode;
    public $details;
    public $headers;

    public function __construct($status, $errorCode, $message, $details = [], $headers = [])
    {
        parent::__construct($message);

        $this->status = $status;
        $this->errorCode = $errorCode;
        $this->details = $details;
        $this->headers = $headers;
    }
}
