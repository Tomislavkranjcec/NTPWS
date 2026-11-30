<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Minimalni router: putanje s parametrima ({id}), 404 i 405 odgovori.
 * Handler je [KlasaKontrolera::class, 'metoda'] ili closure (Request): Response.
 */
final class Router
{
    /** @var array<int,array{method:string,regex:string,names:array,handler:mixed}> */
    private array $routes = [];

    public function get(string $path, mixed $handler): void    { $this->add('GET', $path, $handler); }
    public function post(string $path, mixed $handler): void   { $this->add('POST', $path, $handler); }
    public function patch(string $path, mixed $handler): void  { $this->add('PATCH', $path, $handler); }
    public function delete(string $path, mixed $handler): void { $this->add('DELETE', $path, $handler); }

    public function add(string $method, string $path, mixed $handler): void
    {
        $names = [];
        $regex = preg_replace_callback('#\{([a-zA-Z]+)\}#', static function (array $m) use (&$names): string {
            $names[] = $m[1];
            return '([^/]+)';
        }, rtrim($path, '/') ?: '/');
        $this->routes[] = ['method' => $method, 'regex' => '#^' . $regex . '$#', 'names' => $names, 'handler' => $handler];
    }

    public function dispatch(Request $request): Response
    {
        $allowed = [];
        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $request->path, $matches)) {
                continue;
            }
            if ($route['method'] !== $request->method) {
                $allowed[] = $route['method'];
                continue;
            }
            array_shift($matches);
            $request->params = array_combine($route['names'], $matches) ?: [];

            $handler = $route['handler'];
            if (is_array($handler)) {
                [$class, $method] = $handler;
                return (new $class())->$method($request);
            }
            return $handler($request);
        }
        if ($allowed !== []) {
            return Response::error(405, 'METHOD_NOT_ALLOWED', 'Metoda nije dopuštena za ovu putanju.')
                ->withHeader('Allow', implode(', ', array_unique($allowed)));
        }
        return Response::error(404, 'NOT_FOUND', 'Tražena API putanja ne postoji.');
    }
}
