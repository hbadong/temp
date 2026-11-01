<?php
/**
 * 极简路由器：精确路径 + 命名参数（{name}），无外部依赖。
 */
final class Router
{
    /** @var array<int,array{method:string,regex:string,keys:array<int,string>,handler:callable}> */
    private array $routes = [];

    public function add(string $method, string $pattern, callable $handler): void
    {
        // 与 dispatch 保持同一套归一化：统一去掉尾部斜杠，避免 /x/ 与 /x 匹配不上
        $pattern = '/' . trim($pattern, '/');
        $keys = [];
        $regex = preg_replace_callback('#\{([a-zA-Z_][a-zA-Z0-9_]*)\}#', function ($m) use (&$keys) {
            $keys[] = $m[1];
            return '([^/]+)';
        }, $pattern);
        $this->routes[] = [
            'method'  => strtoupper($method),
            'regex'   => '#^' . $regex . '$#',
            'keys'    => $keys,
            'handler' => $handler,
        ];
    }

    public function get(string $p, callable $h): void  { $this->add('GET', $p, $h); }
    public function post(string $p, callable $h): void { $this->add('POST', $p, $h); }

    public function dispatch(string $method, string $path): void
    {
        // 先解码再归一化：中文、空格等经 URL 编码的参数需还原后才能匹配
        $path = '/' . trim(rawurldecode($path), '/');
        if ($path === '/') {
            $path = '/';
        }
        $method = strtoupper($method);

        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $path, $m)) {
                continue;
            }
            if ($route['method'] !== $method) {
                continue;
            }
            array_shift($m);
            $params = array_combine($route['keys'], $m) ?: [];
            ($route['handler'])($params);
            return;
        }
        http_response_code(404);
        view('errors/404', ['title' => '页面不存在']);
    }
}
