<?php

namespace App;

class Request
{
    public $method;
    public $path;
    public $user;

    private $rawBody;
    private $json;

    public static function capture()
    {
        $request = new self();
        $request->method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $request->path = '/' . trim(preg_replace('#/+#', '/', rawurldecode($path)), '/');

        $request->rawBody = file_get_contents('php://input');

        return $request;
    }

    public function header($name)
    {
        $key = strtoupper(str_replace('-', '_', $name));

        if ($key === 'CONTENT_TYPE') {
            return $_SERVER['CONTENT_TYPE'] ?? null;
        }

        return $_SERVER['HTTP_' . $key] ?? null;
    }

    public function ip()
    {
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }

    public function host()
    {
        return strtolower($_SERVER['HTTP_HOST'] ?? '');
    }

    public function isHttps()
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
    }

    public function isSafe()
    {
        return in_array($this->method, ['GET', 'HEAD', 'OPTIONS'], true);
    }

    /**
     * Decoded JSON body. Only JSON objects are accepted; empty body is an empty object.
     */
    public function json()
    {
        if ($this->json !== null) {
            return $this->json;
        }

        $raw = trim($this->rawBody);
        if ($raw === '') {
            return $this->json = [];
        }

        $data = json_decode($raw, true);
        if (!is_array($data) || ($data !== [] && array_is_list($data))) {
            throw new HttpException(400, 'invalid_json', 'Тело запроса должно быть корректным JSON-объектом');
        }

        return $this->json = $data;
    }
}
