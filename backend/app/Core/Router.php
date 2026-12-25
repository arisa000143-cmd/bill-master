<?php

declare(strict_types=1);

namespace BillMaster\Core;

use Throwable;

final class Router
{
    /** @var list<array{method:string, pattern:string, regex:string, paramNames:list<string>, handler:callable, middlewares:list<callable>}> */
    private array $routes = [];

    public function add(string $method, string $pattern, callable $handler, array $middlewares = []): void
    {
        $paramNames = [];
        $regex = preg_replace_callback('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', function (array $m) use (&$paramNames): string {
            $paramNames[] = $m[1];
            return '([^/]+)';
        }, $pattern);

        $this->routes[] = [
            'method' => strtoupper($method),
            'pattern' => $pattern,
            'regex' => '#^' . $regex . '$#',
            'paramNames' => $paramNames,
            'handler' => $handler,
            'middlewares' => $middlewares,
        ];
    }

    public function get(string $pattern, callable $handler, array $middlewares = []): void
    {
        $this->add('GET', $pattern, $handler, $middlewares);
    }

    public function post(string $pattern, callable $handler, array $middlewares = []): void
    {
        $this->add('POST', $pattern, $handler, $middlewares);
    }

    public function put(string $pattern, callable $handler, array $middlewares = []): void
    {
        $this->add('PUT', $pattern, $handler, $middlewares);
    }

    public function patch(string $pattern, callable $handler, array $middlewares = []): void
    {
        $this->add('PATCH', $pattern, $handler, $middlewares);
    }

    public function delete(string $pattern, callable $handler, array $middlewares = []): void
    {
        $this->add('DELETE', $pattern, $handler, $middlewares);
    }

    public function dispatch(Request $request): Response
    {
        $method = $request->method();
        $path = $request->path();

        if ($method === 'OPTIONS') {
            return Response::raw('', 'text/plain', 204);
        }

        $allowedMethods = [];
        foreach ($this->routes as $route) {
            if (preg_match($route['regex'], $path, $matches)) {
                if ($route['method'] !== $method) {
                    $allowedMethods[] = $route['method'];
                    continue;
                }

                $params = [];
                foreach ($route['paramNames'] as $idx => $name) {
                    $params[$name] = $matches[$idx + 1] ?? null;
                }
                $request->params = $params;

                try {
                    foreach ($route['middlewares'] as $mw) {
                        $mwResult = $mw($request);
                        if ($mwResult instanceof Response) {
                            return $mwResult;
                        }
                    }
                    $result = ($route['handler'])($request);
                    return $result instanceof Response ? $result : Response::success($result);
                } catch (Throwable $e) {
                    $debug = Env::getBool('APP_DEBUG', false);
                    $details = $debug ? ['exception' => $e->getMessage()] : [];
                    return Response::error(
                        $debug ? $e->getMessage() : 'Internal server error',
                        500,
                        'internal_error',
                        $details
                    );
                }
            }
        }

        if ($allowedMethods !== []) {
            return Response::error('Method not allowed', 405, 'method_not_allowed', [
                'allowed' => array_values(array_unique($allowedMethods)),
            ]);
        }

        return Response::error('Endpoint not found', 404, 'not_found');
    }
}
