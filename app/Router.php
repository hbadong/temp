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

        // HEAD 与 GET 同语义（仅不返回正文）：CDN 预检、监控探活、部分爬虫都用 HEAD。
        // 不映射的话这些请求会一路落到末尾的 404，被误判成「页面不存在」。
        if ($method === 'HEAD') {
            $method = 'GET';
        }

        // 内容型栏目的尾斜杠归一：/zi/梓 与 /zi/梓/ 只保留后者，避免重复内容。
        // 仅对 GET 生效，且不触碰 /api、/admin 与静态资源。
        if ($method === 'GET') {
            $raw = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
            if ($raw !== '/' && !str_ends_with($raw, '/') && is_canonical_section($raw)) {
                $q = $_SERVER['QUERY_STRING'] ?? '';
                // REQUEST_URI 是已编码的原始路径，先解码再交给 canonical_path 重新编码，
                // 否则中文会被二次编码成 %25E6%25A2%2593
                redirect(canonical_path(rawurldecode($raw)) . ($q !== '' ? '?' . $q : ''), 301);
            }
        }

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
