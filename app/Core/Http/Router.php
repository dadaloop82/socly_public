<?php
/*
 * SOCLY Project Header
 *
 *   ███████╗  ██████╗  ██████╗ ██╗     ██╗   ██╗
 *   ██╔════╝ ██╔═══██╗██╔════╝ ██║     ╚██╗ ██╔╝
 *   ███████╗ ██║   ██║██║      ██║      ╚████╔╝
 *   ╚════██║ ██║   ██║██║      ██║       ╚██╔╝
 *   ███████║ ╚██████╔╝╚██████╗ ███████╗   ██║
 *   ╚══════╝  ╚═════╝  ╚═════╝ ╚══════╝   ╚═╝
 *
 *   SOCLY — https://socly.it/
 *   Open-source project for association management.
 *   Independent project by Stimpfl Daniel. Free software.
 *   Repository: https://github.com/dadaloop82/socly_public
 *   License: Socly Source-Available License (Community / Base Edition)
 *   Copyright (c) 2026 Socly. All rights reserved.
 *
 *   This header is part of the project identity. Keep it in derived files.
 *
 */


declare(strict_types=1);

namespace Socly\Core\Http;

use Socly\Core\App;
use Socly\Core\View;

final class Router
{
    /** @var list<array{method:string,pattern:string,action:callable|array,permission:?string,middleware:list<string>}> */
    private array $routes = [];

    public function __construct(private readonly App $app)
    {
    }

    public function get(string $pattern, callable|array $action, ?string $permission = null, array $middleware = []): void
    {
        $this->add('GET', $pattern, $action, $permission, $middleware);
    }

    public function post(string $pattern, callable|array $action, ?string $permission = null, array $middleware = []): void
    {
        $this->add('POST', $pattern, $action, $permission, $middleware);
    }

    public function add(string $method, string $pattern, callable|array $action, ?string $permission = null, array $middleware = []): void
    {
        $this->routes[] = [
            'method' => strtoupper($method),
            'pattern' => $pattern,
            'action' => $action,
            'permission' => $permission,
            'middleware' => $middleware,
        ];
    }

    public function dispatch(Request $request): void
    {
        foreach ($this->routes as $route) {
            if ($route['method'] !== $request->method()) {
                continue;
            }
            $params = $this->match($route['pattern'], $request->path());
            if ($params === null) {
                continue;
            }

            foreach ($route['middleware'] as $mw) {
                $instance = $this->app->get($mw);
                $result = $instance->handle($request);
                if ($result !== true) {
                    return;
                }
            }

            if ($route['permission'] !== null && !can($route['permission'])) {
                try {
                    app('logger')->anomaly('http.forbidden', [
                        'path' => $request->path(),
                        'permission' => $route['permission'],
                        'user_id' => auth_user()['id'] ?? null,
                    ]);
                } catch (\Throwable) {
                }
                http_response_code(403);
                $wantsJson = strtolower((string) ($request->header('X-Requested-With') ?? '')) === 'xmlhttprequest'
                    || str_contains(strtolower((string) ($request->header('Accept') ?? '')), 'application/json');
                if ($wantsJson) {
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode([
                        'ok' => false,
                        'message' => __('errors.403'),
                        'permission' => $route['permission'],
                    ], JSON_UNESCAPED_UNICODE);
                    return;
                }
                echo $this->app->get(View::class)->render('errors/403', [], 'layouts/app');
                return;
            }

            $action = $route['action'];
            if (is_array($action)) {
                [$class, $method] = $action;
                $controller = $this->app->get($class);
                $controller->{$method}($request, ...array_values($params));
                return;
            }
            $action($request, ...array_values($params));
            return;
        }

        // A page that exists but was called with another verb (bots POST to / and /dashboard on
        // every host): answer 405 with the allowed methods instead of pretending it is missing.
        $allowed = $this->allowedMethods($request->path());
        if ($allowed !== []) {
            http_response_code(405);
            header('Allow: ' . implode(', ', $allowed));
            $this->logRouteMiss('http.method_not_allowed', [
                'path' => $request->path(),
                'method' => $request->method(),
                'allowed' => implode(', ', $allowed),
            ], false);
            echo $this->app->get(View::class)->render('errors/404', [], 'layouts/app');
            return;
        }

        http_response_code(404);
        // Vulnerability scanners ask for /wp-json, *.yml, /.env … on every instance. The 404 is
        // correct, but logging it as an anomaly buried the real ones: keep the trail at INFO and
        // answer the bot with a bare body instead of rendering the full layout (DB + menus).
        $probe = RequestProbe::isScannerPath($request->path());
        $this->logRouteMiss($probe ? 'http.not_found_probe' : 'http.not_found', [
            'path' => $request->path(),
            'method' => $request->method(),
        ], !$probe);
        if ($probe) {
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Not Found';
            return;
        }
        echo $this->app->get(View::class)->render('errors/404', [], 'layouts/app');
    }

    /** @return list<string> Methods registered for a path, empty when the path does not exist. */
    private function allowedMethods(string $path): array
    {
        $methods = [];
        foreach ($this->routes as $route) {
            if ($this->match($route['pattern'], $path) !== null) {
                $methods[] = $route['method'];
            }
        }
        $methods = array_values(array_unique($methods));
        sort($methods);
        return $methods;
    }

    /** @param array<string, mixed> $context */
    private function logRouteMiss(string $message, array $context, bool $anomaly): void
    {
        try {
            $logger = app('logger');
            if ($anomaly) {
                $logger->anomaly($message, $context);
            } else {
                $logger->info($message, $context);
            }
        } catch (\Throwable) {
        }
    }

    /** @return array<string, string>|null */
    private function match(string $pattern, string $path): ?array
    {
        $regex = preg_replace('#\{([a-zA-Z_]+)\}#', '(?P<$1>[^/]+)', $pattern);
        $regex = '#^' . $regex . '$#';
        if (!preg_match($regex, $path, $matches)) {
            return null;
        }
        $params = [];
        foreach ($matches as $key => $value) {
            if (!is_int($key)) {
                $params[$key] = $value;
            }
        }
        return $params;
    }
}
