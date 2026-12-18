<?php

namespace App;

/**
 * Small path router with a middleware pipeline: middleware($request, $next).
 */
class Router
{
    private $routes = [];
    private $middleware = [];

    public function use($middleware)
    {
        $this->middleware[] = $middleware;

        return $this;
    }

    public function get($path, $handler, $middleware = [])
    {
        return $this->add('GET', $path, $handler, $middleware);
    }

    public function post($path, $handler, $middleware = [])
    {
        return $this->add('POST', $path, $handler, $middleware);
    }

    public function patch($path, $handler, $middleware = [])
    {
        return $this->add('PATCH', $path, $handler, $middleware);
    }

    private function add($method, $path, $handler, $middleware)
    {
        $this->routes[] = compact('method', 'path', 'handler', 'middleware');

        return $this;
    }

    public function dispatch(Request $request)
    {
        try {
            $allowed = [];

            foreach ($this->routes as $route) {
                if ($route['path'] !== $request->path) {
                    continue;
                }

                if ($route['method'] !== $request->method) {
                    $allowed[] = $route['method'];
                    continue;
                }

                return $this->run($request, $route['handler'], $route['middleware']);
            }

            if ($allowed !== []) {
                throw new HttpException(405, 'method_not_allowed', 'Метод не поддерживается для этого адреса', [], [
                    'Allow' => implode(', ', array_unique($allowed)),
                ]);
            }

            throw new HttpException(404, 'not_found', 'Ресурс не найден');
        } catch (HttpException $e) {
            $error = [
                'code' => $e->errorCode,
                'message' => $e->getMessage(),
            ];

            if ($e->details !== []) {
                $error['details'] = $e->details;
            }

            return Response::json(['error' => $error], $e->status, $e->headers);
        }
    }

    private function run(Request $request, $handler, $middleware)
    {
        $next = function (Request $request) use ($handler) {
            return call_user_func($handler, $request);
        };

        foreach (array_reverse(array_merge($this->middleware, $middleware)) as $mw) {
            $next = function (Request $request) use ($mw, $next) {
                return $mw($request, $next);
            };
        }

        return $next($request);
    }
}
