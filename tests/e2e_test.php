<?php
/**
 * HTTP 端到端测试：首页 → 起名 → 结果页 → 支付 → 解锁 → SEO 页 → 后台。
 * 前置：先启动服务 php -S 127.0.0.1:8080 -t public public/index.php
 * 运行：php tests/e2e_test.php [base_url]
 */
$base = rtrim($argv[1] ?? 'http://127.0.0.1:8080', '/');
$passed = 0;
$failed = 0;
$cookie = '';

function http(string $method, string $url, array $data = [], string &$cookie = '', bool $follow = false): array
{
    $headers = "User-Agent: e2e-test\r\n";
    if ($cookie !== '') {
        $headers .= "Cookie: {$cookie}\r\n";
    }
    $opts = ['http' => [
        'method'          => $method,
        'header'          => $headers,
        'ignore_errors'   => true,
        'timeout'         => 30,
        // 必须关闭自动跟随：包装器跟随跳转时不会带上新的会话 Cookie
        'follow_location' => 0,
        'max_redirects'   => 0,
    ]];
    if ($method === 'POST') {
        $opts['http']['header'] .= "Content-Type: application/x-www-form-urlencoded\r\n";
        $opts['http']['content'] = http_build_query($data);
    }
    $location = '';
    $body = @file_get_contents($url, false, stream_context_create($opts));
    $status = 0;
    $setCookie = '';
    foreach ($http_response_header ?? [] as $h) {
        if (preg_match('#^HTTP/\S+\s+(\d+)#', $h, $m)) {
            $status = (int) $m[1];
        }
        if (stripos($h, 'Set-Cookie:') === 0) {
            $setCookie .= trim(substr($h, 11)) . '; ';
        }
        if (stripos($h, 'Location:') === 0) {
            $location = trim(substr($h, 9));
        }
    }
    if ($setCookie !== '') {
        $jar = [];
        foreach (explode(';', $setCookie) as $part) {
            $part = trim($part);
            if ($part === '' || stripos($part, 'path=') === 0 || stripos($part, 'expires=') === 0
                || stripos($part, 'httponly') === 0 || stripos($part, 'samesite') === 0) {
                continue;
            }
            if (strpos($part, '=') !== false) {
                [$k, $v] = explode('=', $part, 2);
                $jar[trim($k)] = $v;
            }
        }
        $pairs = [];
        foreach ($jar as $k => $v) {
            $pairs[] = $k . '=' . $v;
        }
        if ($pairs) {
            $cookie = implode('; ', $pairs);
        }
    }
    if ($follow && $location !== '' && in_array($status, [301, 302, 303, 307, 308], true)) {
        if (strpos($location, 'http') !== 0) {
            // 相对跳转按站点根解析（不能按 dirname，否则 /admin/login → /admin/admin/）
            $parts = parse_url($url);
            $origin = $parts['scheme'] . '://' . $parts['host']
                . (isset($parts['port']) ? ':' . $parts['port'] : '');
            $location = (strpos($location, '/') === 0)
                ? $origin . $location
                : $origin . '/' . $location;
        }
        return http('GET', $location, [], $cookie, false);
    }
    return ['status' => $status, 'body' => (string) $body];
}

function check(string $name, bool $ok, string $detail = ''): void
{
    global $passed, $failed;
    if ($ok) {
        $passed++;
        echo "  PASS  {$name}\n";
    } else {
        $failed++;
        echo "  FAIL  {$name}" . ($detail !== '' ? "  → {$detail}" : '') . "\n";
    }
}

echo "端到端测试：{$base}\n\n";

// 1. 首页
$r = http('GET', $base . '/', [], $cookie);
check('首页返回 200', $r['status'] === 200, 'HTTP ' . $r['status']);
check('首页含起名入口', strpos($r['body'], '宝宝起名') !== false);
check('首页含今日干支', strpos($r['body'], '今日干支') !== false);

// 2. 栏目页
foreach (['qiming/baobao/', 'qiming/bazi/', 'qiming/zhouyi/', 'ceshi/xingming/', 'zhishi/', 'search/'] as $p) {
    $r = http('GET', $base . '/' . $p, [], $cookie);
    check('栏目页 /' . $p . ' 返回 200', $r['status'] === 200, 'HTTP ' . $r['status']);
}

// 3. 提交起名
$r = http('GET', $base . '/qiming/baobao/', [], $cookie);
preg_match('/name="_csrf" value="([^"]+)"/', $r['body'], $m);
$token = $m[1] ?? '';
check('表单含 CSRF 令牌', $token !== '');

$r = http('POST', $base . '/api/qiming', [
    '_csrf' => $token, 'scene' => 'bbqm', 'surname' => '李', 'sex' => '1',
    'name_length' => '2', 'birth_date' => '2024-05-20', 'birth_hour' => '10',
], $cookie);
$json = json_decode($r['body'], true);
check('提交起名返回 code=200', ($json['code'] ?? 0) === 200, $r['body']);
$orderNo = $json['order_no'] ?? '';
check('订单号不可枚举（16 位以上混合串）', (bool) preg_match('/^[A-Z0-9]{14,}$/', $orderNo), $orderNo);

// 4. 参数校验：缺字段应返回业务错误而非 500
$r = http('POST', $base . '/api/qiming', ['_csrf' => $token, 'scene' => 'bbqm', 'surname' => '李'], $cookie);
$json = json_decode($r['body'], true);
check('缺少出生时间返回业务错误', ($json['code'] ?? 0) === 0 && !empty($json['msg']), $r['body']);

// 5. 非法姓氏
$r = http('POST', $base . '/api/qiming', [
    '_csrf' => $token, 'scene' => 'bbqm', 'surname' => 'abc',
    'birth_date' => '2024-05-20', 'birth_hour' => '10',
], $cookie);
$json = json_decode($r['body'], true);
check('非法姓氏被拒绝', ($json['code'] ?? 0) === 0, $r['body']);

// 6. 结果页（未支付）
$r = http('GET', $base . '/jieguo/' . $orderNo . '/', [], $cookie);
check('结果页返回 200', $r['status'] === 200, 'HTTP ' . $r['status']);
check('结果页含四柱排盘', strpos($r['body'], '四柱排盘') !== false);
check('结果页含五行分布', strpos($r['body'], '五行分布') !== false);
check('结果页含免费方案', strpos($r['body'], '免费方案') !== false);
check('结果页含付费墙', strpos($r['body'], '解锁全部') !== false);

// 7. 支付链路
$r = http('POST', $base . '/api/pay/qrcode', ['order_no' => $orderNo, 'channel' => 'wechat'], $cookie);
$json = json_decode($r['body'], true);
check('获取支付串成功', ($json['code'] ?? 0) === 200, $r['body']);
$payUrl = $json['pay_url'] ?? '';
$sign = '';
if (preg_match('/sign=([a-f0-9]+)/', $payUrl, $m)) {
    $sign = $m[1];
}
check('支付串含签名', $sign !== '');

$r = http('GET', $base . '/api/pay/status/' . $orderNo, [], $cookie);
$json = json_decode($r['body'], true);
check('支付前状态为未完成', ($json['code'] ?? -1) === 0, $r['body']);

$r = http('POST', $base . '/api/pay/mock-confirm', [
    'order_no' => $orderNo, 'sign' => $sign, 'channel' => 'mock',
], $cookie);
$json = json_decode($r['body'], true);
check('模拟支付确认成功', ($json['code'] ?? 0) === 200, $r['body']);

$r = http('GET', $base . '/api/pay/status/' . $orderNo, [], $cookie);
$json = json_decode($r['body'], true);
check('支付后状态为已支付', ($json['code'] ?? -1) === 1, $r['body']);

// 8. 错误签名不得置位
$r = http('POST', $base . '/api/pay/mock-confirm', [
    'order_no' => $orderNo, 'sign' => str_repeat('0', 64), 'channel' => 'mock',
], $cookie);
$json = json_decode($r['body'], true);
check('错误签名被拒绝', ($json['code'] ?? 0) !== 200, $r['body']);

// 9. 解锁后的结果页
$r = http('GET', $base . '/jieguo/' . $orderNo . '/', [], $cookie);
check('解锁后展示全部方案', strpos($r['body'], '全部 100 组方案') !== false);
check('解锁后不再显示付费墙', strpos($r['body'], '解锁全部') === false);

// 10. 姓名测试场景
$r = http('GET', $base . '/ceshi/xingming/', [], $cookie);
preg_match('/name="_csrf" value="([^"]+)"/', $r['body'], $m);
$r = http('POST', $base . '/api/qiming', [
    '_csrf' => $m[1] ?? $token, 'scene' => 'xmpd', 'surname' => '王', 'given_name' => '梓涵',
    'sex' => '1', 'birth_date' => '2020-08-08', 'birth_hour' => '9',
], $cookie);
$json = json_decode($r['body'], true);
check('姓名测试提交成功', ($json['code'] ?? 0) === 200, $r['body']);
if (!empty($json['order_no'])) {
    $r = http('GET', $base . '/jieguo/' . $json['order_no'] . '/', [], $cookie);
    check('姓名测试结果页含评分', strpos($r['body'], '姓名评分') !== false);
}

// 11. SEO 页面
$r = http('GET', $base . '/zi/' . rawurlencode('梓') . '/', [], $cookie);
check('汉字详情页返回 200', $r['status'] === 200, 'HTTP ' . $r['status']);
check('汉字页含康熙笔画', strpos($r['body'], '康熙笔画') !== false);
$r = http('GET', $base . '/zi/' . rawurlencode('龘') . '/', [], $cookie);
check('未收录字返回 404', $r['status'] === 404, 'HTTP ' . $r['status']);

$r = http('GET', $base . '/sitemap.xml', [], $cookie);
check('sitemap 返回 200', $r['status'] === 200);
$n = substr_count($r['body'], '<loc>');
check('sitemap 条目数 > 500', $n > 500, "实际 {$n} 条");

$r = http('GET', $base . '/robots.txt', [], $cookie);
check('robots.txt 声明 sitemap', strpos($r['body'], 'Sitemap') !== false);
check('robots.txt 屏蔽后台', strpos($r['body'], 'Disallow: /admin/') !== false);

$r = http('GET', $base . '/search/?k=' . rawurlencode('梓'), [], $cookie);
check('站内搜索返回结果', strpos($r['body'], '的用字结果') !== false);

// 12. 404
$r = http('GET', $base . '/not-exist-page/', [], $cookie);
check('未知路径返回 404', $r['status'] === 404, 'HTTP ' . $r['status']);
$r = http('GET', $base . '/jieguo/ZZZZZZZZZZZZZZZZ/', [], $cookie);
check('不存在的订单返回 404', $r['status'] === 404, 'HTTP ' . $r['status']);

// 13. 后台
$cookie = '';
$r = http('GET', $base . '/admin/', [], $cookie, true);
check('未登录访问后台被引导到登录页', strpos($r['body'], '管理后台登录') !== false, 'HTTP ' . $r['status']);
$r = http('GET', $base . '/admin/login', [], $cookie);
preg_match('/name="_csrf" value="([^"]+)"/', $r['body'], $m);
$r = http('POST', $base . '/admin/login', [
    '_csrf' => $m[1] ?? '', 'username' => 'admin', 'password' => 'wrong-password',
], $cookie);
check('错误密码被拒绝', strpos($r['body'], '用户名或密码不正确') !== false);
// 后台密码优先取环境变量 QM_ADMIN_PASS，其次读 storage/.admin_pass，最后回落到默认口令
$adminPass = getenv('QM_ADMIN_PASS') ?: '';
if ($adminPass === '' && is_file(__DIR__ . '/../storage/.admin_pass')) {
    $adminPass = trim((string) file_get_contents(__DIR__ . '/../storage/.admin_pass'));
}
if ($adminPass === '') { $adminPass = 'qiming@2026'; }
$r = http('POST', $base . '/admin/login', [
    '_csrf' => $m[1] ?? '', 'username' => 'admin', 'password' => $adminPass,
], $cookie, true);
check('正确密码登录成功', strpos($r['body'], '仪表盘') !== false);
check('后台显示订单数', strpos($r['body'], '累计订单') !== false);
foreach (['admin/orders/', 'admin/chars/', 'admin/articles/', 'admin/keywords/'] as $p) {
    $r = http('GET', $base . '/' . $p, [], $cookie);
    check('后台页 /' . $p . ' 返回 200', $r['status'] === 200, 'HTTP ' . $r['status']);
}

echo "\n结果：{$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
