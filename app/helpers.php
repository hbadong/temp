<?php
/** 视图输出转义 */
function e(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** 生成站内绝对路径（支持子目录部署） */
function url(string $path = '/'): string
{
    return rtrim(Config::get('app.base_url', ''), '/') . '/' . ltrim($path, '/');
}

function redirect(string $path, int $code = 302): void
{
    header('Location: ' . (preg_match('#^https?://#', $path) ? $path : url($path)), true, $code);
    exit;
}

/** 统一 JSON 输出 */
function json_out(array $payload, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function json_ok(array $data = []): void
{
    json_out(array_merge(['code' => 200, 'msg' => 'ok'], $data));
}

function json_fail(string $msg, int $code = 0): void
{
    json_out(['code' => $code, 'msg' => $msg]);
}

function post(string $key, $default = ''): string
{
    $v = $_POST[$key] ?? $default;
    return is_string($v) ? trim($v) : (string) $default;
}

function get_param(string $key, $default = ''): string
{
    $v = $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : (string) $default;
}

/**
 * 按需启动会话。
 * 只有真正依赖会话的功能才调它：CSRF 令牌、后台登录态。内容页不需要会话。
 */
function session_boot(): void
{
    if (PHP_SAPI === 'cli' || session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    // secure 只在 HTTPS 下加：本地 http 调试时加上会导致会话 cookie 发不出去。
    // 反向代理/CDN 下源站看到的是 http，必须读 X-Forwarded-Proto，否则生产会漏掉这个标志。
    $proto = strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '');
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || $proto === 'https';
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => $https]);
    session_start();
}

/** CSRF */
function csrf_token(): string
{
    session_boot();
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_verify(): void
{
    session_boot();
    $token = $_POST['_csrf'] ?? '';
    if (!is_string($token) || $token === '' || !hash_equals($_SESSION['_csrf'] ?? '', $token)) {
        json_fail('请求校验失败，请刷新页面重试', 419);
    }
}

function client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

/**
 * 不可枚举的订单号：时间前缀 + 随机段，避免被遍历猜单。
 */
function make_order_no(): string
{
    return date('ymd') . strtoupper(bin2hex(random_bytes(6)));
}

/** 极简视图渲染 */
function view(string $name, array $data = [], string $layout = 'layouts/main'): void
{
    $file = __DIR__ . '/Views/' . $name . '.php';
    if (!is_file($file)) {
        throw new RuntimeException('视图不存在: ' . $name);
    }
    $data['__view'] = $file;
    $layoutFile = __DIR__ . '/Views/' . $layout . '.php';
    extract($data, EXTR_SKIP);
    ob_start();
    include $file;
    $content = ob_get_clean();
    include $layoutFile;
}

/**
 * 绝对 URL：canonical、og:url 与结构化数据都要求绝对地址。
 * 配置了 base_url 就用配置值，否则按当前请求的协议与域名拼接。
 */
function site_url(string $path = ''): string
{
    $base = rtrim(app('base_url', ''), '/');
    if ($base === '') {
        // 反向代理/CDN 下源站看到的是 http，需读 X-Forwarded-Proto 才能还原真实协议，
        // 否则 canonical 与 og:url 会写成 http，与 sitemap 里的 https 自相矛盾。
        $proto = strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '');
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || $proto === 'https';
        $base = ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
    }
    return $base . '/' . ltrim($path, '/');
}

/**
 * 需要做「尾斜杠归一」的内容型栏目前缀。
 * /admin、/api 与静态资源不做归一，避免破坏既有路由与文件直出。
 */
function canonical_sections(): array
{
    return ['zi', 'zidian', 'tag', 'mingzi', 'xingshi', 'shici', 'shengxiao', 'wuxing', 'paihang',
        'xiaoming', 'wangming', 'youximing', 'chongwuming', 'yingwenming', 'gongsi', 'dianpu', 'pinpai',
        'zhishi', 'chongming', 'shangbiao', 'search', 'nianfen', 'about',
        // 起名与姓名测试栏目也必须归一：否则 /qiming/baobao 与 /qiming/baobao/ 同时可访问，
        // 蜘蛛会把抓取预算花在同一内容的两个地址上
        'qiming', 'ceshi'];
}

/** 该路径是否属于内容型栏目（需要统一带尾斜杠） */
function is_canonical_section(string $path): bool
{
    $p = trim($path, '/');
    if ($p === '' || str_contains(basename($p), '.')) {
        return false;
    }
    $seg = explode('/', $p)[0];
    return in_array($seg, canonical_sections(), true);
}

/** 生成带编码的规范化路径（中文按段 rawurlencode，与 sitemap 保持一致） */
function canonical_path(string $path): string
{
    $p = trim($path, '/');
    if ($p === '') {
        return '/';
    }
    $encoded = implode('/', array_map('rawurlencode', explode('/', $p)));
    return '/' . $encoded . (is_canonical_section($p) ? '/' : '');
}

/**
 * 分页参数。
 *
 * 站内分页链接一律由视图生成 ?p=N（taxonomy/list、name/index 的 $link/$qs 都是），
 * 但这里原先只读 ?page=N，两者对不上，导致字库分面、诗词分类、标签页的
 * 「下一页」点下去仍是第 1 页。以 p 为准，page 保留为兼容别名。
 */
function page_no(): int
{
    $raw = get_param('p');
    if ($raw === '') {
        $raw = get_param('page', '1');
    }
    $p = (int) $raw;
    return $p < 1 ? 1 : $p;
}

/**
 * 越界页码守卫。
 *
 * ?p=N 超过实际页数时，列表切片为空但页面仍返回 200，形成「软 404」：
 * 搜索引擎会把这种空列表页当成低质页收录，rel=prev 也会指向一份没有内容的页面。
 * 这里在渲染前拦掉，直接给 404。
 */
function page_guard(int $total, int $per): void
{
    $per = max(1, $per);
    $pages = max(1, (int) ceil($total / $per));
    if (page_no() > $pages) {
        http_response_code(404);
        view('errors/404', ['title' => '页码超出范围']);
        exit;
    }
}

/** 取配置的应用名等 */
function app(string $key, $default = null)
{
    return Config::get('app.' . $key, $default);
}

/** 驱动无关的随机排序片段（MySQL 用 RAND()，SQLite 用 RANDOM()） */
function sql_rand(): string
{
    return Config::get('db.driver') === 'sqlite' ? 'RANDOM()' : 'RAND()';
}

/** 支付签名：订单号 + 金额 + 密钥 */
function pay_sign(string $orderNo, string $amount): string
{
    return hash_hmac('sha256', $orderNo . '|' . $amount, (string) app('pay_sign_key'));
}

/** 校验支付签名（时序安全比较） */
function pay_sign_verify(string $orderNo, string $amount, string $sign): bool
{
    return hash_equals(pay_sign($orderNo, $amount), $sign);
}

/**
 * 浏览计数缓冲文件：放在本地临时盘，不落在数据库所在盘上。
 * 可用 QM_VIEW_BUFFER_DIR 覆盖（例如容器里挂 tmpfs）。
 */
function view_buffer_file(): string
{
    $dir = getenv('QM_VIEW_BUFFER_DIR');
    if (!$dir) {
        $dir = sys_get_temp_dir();
    }
    return rtrim($dir, '/') . '/qiming_views.log';
}

/**
 * 记一次浏览。不直接写库，先追加到本地缓冲文件，攒够一批再合并落库。
 * 原因：名字详情页/文章页原先每浏览一次就 UPDATE 一次，而库常放在网络盘上，
 * 一次 UPDATE 要经历「建日志→fsync→写页→fsync→删日志」，是整个请求里最慢的一段；
 * 合并成一批后用单个事务提交，fsync 次数从「每次浏览一次」降到「每批一次」。
 */
function view_bump(string $table, int $id): void
{
    if ($id <= 0 || !in_array($table, ['qm_name', 'qm_article'], true)) {
        return;
    }
    $file = view_buffer_file();
    $line = $table . ':' . $id . "\n";
    if (@file_put_contents($file, $line, FILE_APPEND | LOCK_EX) === false) {
        return; // 计数失败不能影响页面
    }
    clearstatcache(true, $file);
    $size = @filesize($file);
    // 攒够一批（或小概率兜底，避免低流量时缓冲一直不落库）再合并
    if (($size !== false && $size >= 2048) || random_int(1, 50) === 1) {
        view_flush($file);
    }
}

/** 把缓冲文件里的浏览记录合并成一次事务写库 */
function view_flush(string $file): void
{
    $fh = @fopen($file, 'r+');
    if ($fh === false) {
        return;
    }
    if (!flock($fh, LOCK_EX | LOCK_NB)) {
        fclose($fh); // 已有其他进程在合并，跳过
        return;
    }
    $content = (string) stream_get_contents($fh);
    ftruncate($fh, 0);
    rewind($fh);
    flock($fh, LOCK_UN);
    fclose($fh);

    $counts = [];
    foreach (explode("\n", $content) as $line) {
        $pos = strrpos($line, ':');
        if ($pos === false) {
            continue;
        }
        $table = substr($line, 0, $pos);
        $id = (int) substr($line, $pos + 1);
        if ($id > 0 && in_array($table, ['qm_name', 'qm_article'], true)) {
            $counts[$table][$id] = ($counts[$table][$id] ?? 0) + 1;
        }
    }
    if (!$counts) {
        return;
    }
    $pdo = Db::pdo();
    try {
        $pdo->beginTransaction();
        foreach ($counts as $table => $ids) {
            $st = $pdo->prepare("UPDATE {$table} SET views = views + ? WHERE id = ?");
            foreach ($ids as $id => $n) {
                $st->execute([$n, $id]);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        // 合并失败不回写缓冲，丢弃这一批即可，不能影响正常浏览
    }
}

/**
 * 极简文件缓存：给「读多写少、不要求实时」的小统计用。
 * 典型场景是首页的几条 COUNT(*)：它们每次请求都要全表扫描，但数值几分钟内不会变。
 * 取不到或写不进去时直接回落到实时计算，缓存不可用不能影响页面。
 */
function cache_remember(string $key, int $ttl, callable $fn)
{
    $dir = getenv('QM_CACHE_DIR');
    if (!$dir) {
        $dir = sys_get_temp_dir();
    }
    $file = rtrim($dir, '/') . '/qiming_cache_' . md5($key) . '.json';
    if (is_file($file) && (time() - (int) @filemtime($file)) < $ttl) {
        $raw = @file_get_contents($file);
        if ($raw !== false) {
            $data = json_decode($raw, true);
            if (is_array($data) && array_key_exists('v', $data)) {
                return $data['v'];
            }
        }
    }
    $value = $fn();
    @file_put_contents($file, json_encode(['v' => $value]), LOCK_EX);
    return $value;
}

/** 行内 markdown：先整体转义，再套标签；链接只放行站内相对路径与 http(s) */
function prose_inline(string $s): string
{
    $s = e($s);
    $s = preg_replace_callback(
        '/\[([^\]]+)\]\(([^)\s]+)\)/u',
        static function (array $m): string {
            $href = $m[2];
            if (!preg_match('#^(https?://|/)#i', $href)) {
                return $m[1];
            }
            return '<a href="' . $href . '">' . $m[1] . '</a>';
        },
        $s
    );
    $s = preg_replace('/\*\*([^*]+)\*\*/u', '<strong>$1</strong>', $s);
    return (string) $s;
}

/** 拆一行 markdown 表格 */
function prose_row(string $line): array
{
    return array_map('trim', explode('|', trim(trim($line), '|')));
}

/**
 * 文章正文的轻量 markdown 渲染。
 * 支持 ## / ### 标题、- 无序列表、1. 有序列表、| 表格 |、**粗体**、[文字](站内链接)。
 * 其余内容按普通段落输出。文本一律先转义，不执行任何原始 HTML。
 */
function prose(?string $text): string
{
    $text  = str_replace(["\r\n", "\r"], "\n", (string) $text);
    $lines = explode("\n", $text);
    $n     = count($lines);
    $out   = [];
    $para  = [];
    $i     = 0;

    $flush = static function () use (&$para, &$out): void {
        if ($para) {
            $out[] = '<p>' . implode('<br>', $para) . '</p>';
            $para  = [];
        }
    };

    while ($i < $n) {
        $t = trim($lines[$i]);
        if ($t === '') { $flush(); $i++; continue; }

        if (preg_match('/^(#{1,4})\s+(.+)$/u', $t, $m)) {
            $flush();
            $lv  = min(4, strlen($m[1]));
            $out[] = '<h' . $lv . '>' . prose_inline($m[2]) . '</h' . $lv . '>';
            $i++;
            continue;
        }

        if ($t[0] === '|' && $i + 1 < $n && preg_match('/^\|[\s:|-]+\|$/', trim($lines[$i + 1]))) {
            $flush();
            $head = prose_row($t);
            $i += 2;
            $rows = [];
            while ($i < $n && trim($lines[$i]) !== '' && trim($lines[$i])[0] === '|') {
                $rows[] = prose_row(trim($lines[$i]));
                $i++;
            }
            $html = '<div class="prose-table-wrap"><table class="prose-table"><thead><tr>';
            foreach ($head as $c) { $html .= '<th>' . prose_inline($c) . '</th>'; }
            $html .= '</tr></thead><tbody>';
            foreach ($rows as $r) {
                $html .= '<tr>';
                foreach ($r as $c) { $html .= '<td>' . prose_inline($c) . '</td>'; }
                $html .= '</tr>';
            }
            $out[] = $html . '</tbody></table></div>';
            continue;
        }

        if (preg_match('/^[-*]\s+(.+)$/u', $t, $m)) {
            $flush();
            $items = [];
            while ($i < $n && preg_match('/^[-*]\s+(.+)$/u', trim($lines[$i]), $mm)) {
                $items[] = '<li>' . prose_inline($mm[1]) . '</li>';
                $i++;
            }
            $out[] = '<ul>' . implode('', $items) . '</ul>';
            continue;
        }

        if (preg_match('/^\d+[.)]\s+(.+)$/u', $t, $m)) {
            $flush();
            $items = [];
            while ($i < $n && preg_match('/^\d+[.)]\s+(.+)$/u', trim($lines[$i]), $mm)) {
                $items[] = '<li>' . prose_inline($mm[1]) . '</li>';
                $i++;
            }
            $out[] = '<ol>' . implode('', $items) . '</ol>';
            continue;
        }

        $para[] = prose_inline($t);
        $i++;
    }
    $flush();
    return implode("\n", $out);
}

/**
 * 后台分页器：上一页 / 页码（超长自动省略）/ 下一页 / 当前页信息。
 * $qs 为当前查询串（不含 p），翻页时会被保留。
 */
function pager_html(int $page, int $pages, string $base, array $qs = [], int $window = 2): string
{
    if ($pages <= 1) {
        return '';
    }
    $page = max(1, min($page, $pages));
    $link = function (int $p) use ($base, $qs): string {
        $q = array_filter(array_merge($qs, ['p' => $p]), fn($v) => $v !== '' && $v !== null);
        return url($base . ($q ? '?' . http_build_query($q) : ''));
    };

    $out = ['<div class="pager">'];
    $out[] = $page > 1
        ? '<a href="' . e($link($page - 1)) . '" rel="prev">上一页</a>'
        : '<span class="dis">上一页</span>';

    $dots = false;
    for ($i = 1; $i <= $pages; $i++) {
        $near = $i === 1 || $i === $pages || abs($i - $page) <= $window;
        if ($near) {
            $out[] = $i === $page
                ? '<span class="cur">' . $i . '</span>'
                : '<a href="' . e($link($i)) . '">' . $i . '</a>';
            $dots = false;
        } elseif (!$dots) {
            $out[] = '<span class="dis">…</span>';
            $dots = true;
        }
    }

    $out[] = $page < $pages
        ? '<a href="' . e($link($page + 1)) . '" rel="next">下一页</a>'
        : '<span class="dis">下一页</span>';
    $out[] = '<span class="muted">第 ' . $page . ' / ' . $pages . ' 页</span>';
    $out[] = '</div>';

    return implode('', $out);
}

/**
 * 是否输出百度「自动推送」脚本。
 *
 * 自动推送靠 Referer 识别站点，不需要 token 参与，但只在站点已接入百度、
 * 且是公网地址时才有意义：本地与临时隧道域名不输出，避免无意义请求。
 */
function baidu_auto_push(): bool
{
    if (trim((string) (getenv('QM_BAIDU_TOKEN') ?: '')) === '') {
        return false;
    }
    $base = rtrim((string) app('base_url'), '/');
    if ($base === '') {
        return false;
    }
    $host = (string) parse_url($base, PHP_URL_HOST);
    if ($host === '' || in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
        return false;
    }
    return !str_contains($host, 'trycloudflare.com');
}
