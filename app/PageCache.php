<?php
/**
 * 整页输出缓存。
 *
 * 内容站的特点是页面在若干分钟内基本不变，而 PHP 渲染本身是有成本的：一次请求要跑
 * 十几条查询、渲染模板、拼出二三十 KB 的 HTML。整页缓存把这一整段省掉——命中时只读
 * 一个文件就返回，连数据库连接都不会建立。
 *
 * 只缓存同时满足这些条件的响应：
 *   - GET 请求；
 *   - 路径不在私有/接口前缀下（/admin、/api、/pay、/jieguo），且不含 /search；
 *   - 状态码 200，没有 Location 跳转头；
 *   - 响应体不超过上限。
 *
 * 存的是**整个响应**（状态码 + 响应头 + 正文），不只是正文。HTTP 响应里正文只是三部分之一，
 * 只存正文会在命中时丢掉控制器声明的 Content-Type——PHP 会补上默认的 text/html，
 * 于是 /sitemap.xml 变成 text/html、/robots.txt 也变成 text/html，爬虫侧直接失效。
 *
 * 表单页（首页、起名表单、崇名查询）里带 CSRF 令牌，令牌是随会话变化的随机值，
 * 直接缓存会让所有访问者拿到同一个已失效的令牌、表单提交全部失败。所以存入时把当前
 * 令牌替换成占位符，命中时再换回访问者自己的令牌——这样带表单的页面同样可以缓存，
 * 而且没有削弱 CSRF 校验（每个访问者拿到的仍是自己会话里的那个令牌）。
 */
final class PageCache
{
    /** 绝不整页缓存的路径前缀：会话相关，或按单号取私有数据 */
    private const DENY_PREFIX = ['/admin', '/api', '/pay', '/jieguo'];

    /** 缓存体上限；超过就不缓存（sitemap 偏大，但仍在限内） */
    private const MAX_BYTES = 4194304;

    private const TOKEN_PLACEHOLDER = '<!--QM_CSRF_PLACEHOLDER-->';

    /**
     * 不随响应一起缓存、也不重放的头。
     * Set-Cookie 尤其不能存：存了就会把某一个访问者的会话 cookie 发给所有人
     *（等于会话固定），而带表单的页面本来就会下发 Set-Cookie。
     */
    private const HEADER_DENY = ['set-cookie', 'set-cookie2', 'location', 'x-page-cache'];

    public static function enabled(): bool
    {
        return (bool) Config::get('app.page_cache', false);
    }

    private static function ttl(): int
    {
        $t = (int) Config::get('app.page_cache_ttl', 600);
        return $t > 0 ? $t : 600;
    }

    private static function dir(): string
    {
        $d = getenv('QM_CACHE_DIR');
        if (!$d) {
            $d = sys_get_temp_dir();
        }
        return rtrim($d, '/');
    }

    /**
     * 版本号。内容重新生成后 bump 一次，所有旧缓存立刻不可达。
     * 放在文件里而不是进程内，多进程与多机才能看到同一次失效。
     */
    private static function version(): string
    {
        $v = @file_get_contents(self::dir() . '/qiming_pagecache_version.txt');
        return ($v === false || trim($v) === '') ? '0' : trim($v);
    }

    /**
     * 清理过期文件，返回删掉的个数。
     *
     * 过期的缓存只是「不再被读取」，文件本身不会自己消失：一个 1.4 万 URL 的站
     * 抓一遍就是 1.4 万个文件、两百多 MB，不清就会一直堆着。这里按 mtime 判过期。
     * 平时由 store() 以约 1% 的概率顺带触发，也可以用 cron 定期跑。
     */
    public static function gc(): int
    {
        $now = time();
        $ttl = self::ttl();
        $n = 0;
        foreach ((array) @glob(self::dir() . '/qiming_page_*.html') as $f) {
            if (($now - (int) @filemtime($f)) >= $ttl && @unlink($f)) {
                $n++;
            }
        }
        return $n;
    }

    /** 内容变了：删掉全部页面缓存并换版本号。返回清掉的文件数。 */
    public static function flush(): int
    {
        $n = 0;
        foreach ((array) @glob(self::dir() . '/qiming_page_*.html') as $f) {
            if (@unlink($f)) {
                $n++;
            }
        }
        @file_put_contents(self::dir() . '/qiming_pagecache_version.txt', (string) time(), LOCK_EX);
        return $n;
    }

    public static function cacheable(string $method, string $path): bool
    {
        if (!self::enabled() || strtoupper($method) !== 'GET') {
            return false;
        }
        $p = '/' . trim($path, '/');
        foreach (self::DENY_PREFIX as $d) {
            if ($p === $d || str_starts_with($p, $d . '/')) {
                return false;
            }
        }
        // 搜索每次都要写搜索日志（后台「搜索词分析」靠它），缓存会把日志丢掉
        if (str_contains($p, '/search')) {
            return false;
        }
        return true;
    }

    private static function file(string $path, string $query): string
    {
        return self::dir() . '/qiming_page_' . md5(self::version() . "\n" . $path . "\n" . $query) . '.html';
    }

    /**
     * 拆出「元信息 + 正文」。首行是 JSON 元信息，其余是正文。
     * 首行不是合法元信息（旧格式文件）时返回 null，由调用方按「无头」处理。
     *
     * @return array{s:int,h:array<string,string>,b:string}|null
     */
    private static function splitMeta(string $raw): ?array
    {
        $nl = strpos($raw, "\n");
        if ($nl === false || $nl > 4096) {
            return null;
        }
        $meta = json_decode(substr($raw, 0, $nl), true);
        if (!is_array($meta) || !isset($meta['h']) || !is_array($meta['h'])) {
            return null;
        }
        return [
            's' => (int) ($meta['s'] ?? 200),
            'h' => $meta['h'],
            'b' => substr($raw, $nl + 1),
        ];
    }

    /** 命中则返回可直接输出的 HTML（令牌已换成本次访问者的），否则 null */
    public static function fetch(string $method, string $path, string $query): ?string
    {
        if (!self::cacheable($method, $path)) {
            return null;
        }
        $f = self::file($path, $query);
        if (!is_file($f) || (time() - (int) @filemtime($f)) >= self::ttl()) {
            return null;
        }
        $raw = @file_get_contents($f);
        if ($raw === false || $raw === '') {
            return null;
        }
        $meta = self::splitMeta($raw);
        if ($meta === null) {
            // 升级前写入的旧格式（只有正文，没有响应头）。这种文件不能拿去用——
            // 用它就等于发出一个丢了 Content-Type 的响应，当作未命中重新生成即可。
            return null;
        }
        http_response_code($meta['s']);
        foreach ($meta['h'] as $name => $value) {
            header($name . ': ' . $value);
        }
        $body = $meta['b'];
        if ($body === '') {
            return null;
        }
        if (str_contains($body, self::TOKEN_PLACEHOLDER)) {
            session_boot();
            $body = str_replace(self::TOKEN_PLACEHOLDER, csrf_token(), $body);
        }
        return $body;
    }

    /** 存下这次响应；返回是否真的缓存了（调用方据此打 X-Page-Cache 头） */
    public static function store(string $method, string $path, string $query, string $body): bool
    {
        if (!self::cacheable($method, $path) || $body === '' || strlen($body) > self::MAX_BYTES) {
            return false;
        }
        if (http_response_code() !== 200 || headers_sent()) {
            return false;
        }
        foreach (headers_list() as $h) {
            if (stripos($h, 'Location:') === 0 || stripos($h, 'Content-Type: application/json') === 0) {
                return false;
            }
        }
        // 令牌换成占位符：让带表单的页面也能被所有访问者复用
        if (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['_csrf'])) {
            $token = (string) $_SESSION['_csrf'];
            if ($token !== '' && str_contains($body, $token)) {
                $body = str_replace($token, self::TOKEN_PLACEHOLDER, $body);
            }
        }
        // 过期文件不会自动消失，写入时以约 1% 的概率顺带清理一次
        if (random_int(1, 100) === 1) {
            self::gc();
        }
        // 连状态码与响应头一起存：只存正文会在命中时丢掉 Content-Type 这类语义
        $headers = [];
        foreach (headers_list() as $h) {
            $pos = strpos($h, ':');
            if ($pos === false) {
                continue;
            }
            $name = trim(substr($h, 0, $pos));
            if (in_array(strtolower($name), self::HEADER_DENY, true)) {
                continue;
            }
            $headers[$name] = trim(substr($h, $pos + 1));
        }
        $meta = json_encode(['s' => 200, 'h' => $headers], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
        return @file_put_contents(self::file($path, $query), $meta . $body, LOCK_EX) !== false;
    }
}
