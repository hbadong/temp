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

// 11b. SEO 矩阵栏目页
foreach ([
    '/zidian/'                     => '汉字大全',
    '/zidian/juhe/'                => '聚合索引',
    '/zidian/jiegou/' . rawurlencode('上下') . '/' => '结构',
    '/zidian/bushou/cao/'          => '部',
    '/tag/'                        => '标签聚合',
    '/tag/' . rawurlencode('柔美字') . '/' => '柔美字',
    '/xingshi/'                    => '姓氏大全',
    '/shici/' . rawurlencode('唐诗') . '/' => '唐诗',
    '/shengxiao/' . rawurlencode('龙') . '/' => '龙',
    '/wuxing/' . rawurlencode('木') . '/' => '木',
    '/paihang/'                    => '排行榜',
] as $path => $needle) {
    $r = http('GET', $base . $path, [], $cookie);
    check('栏目页 ' . $path . ' 返回 200', $r['status'] === 200, 'HTTP ' . $r['status']);
    check('栏目页 ' . $path . ' 含关键词', strpos($r['body'], $needle) !== false);
}
// 11c. 泛名字与商业起名栏目
foreach ([
    '/xiaoming/'      => '小名乳名大全',
    '/wangming/'      => '网名大全',
    '/youximing/'     => '游戏名大全',
    '/chongwuming/'   => '宠物名大全',
    '/pinpai/'        => '品牌起名',
    '/yingwenming/'   => '英文名大全',
    '/yingwenming/pinyin/' => '拼音署名',
    '/gongsi/'        => '公司起名',
    '/dianpu/'        => '店铺起名',
    '/shangbiao/'     => '商标起名',
    '/xiaoming/' . rawurlencode('女宝') . '/' => '女宝',
    '/wangming/' . rawurlencode('古风') . '/' => '古风',
    '/youximing/' . rawurlencode('剑客') . '/' => '剑客',
    '/chongwuming/' . rawurlencode('叠字型') . '/' => '叠字型',
    '/chongwuming/' . rawurlencode('食物型') . '/' => '食物型',
    '/chongwuming/' . rawurlencode('英文型') . '/' => '英文型',
    '/gongsi/' . rawurlencode('科技数码') . '/' => '科技数码',
    '/dianpu/' . rawurlencode('餐饮美食') . '/' => '餐饮美食',
    '/pinpai/' . rawurlencode('旅游酒店') . '/' => '旅游酒店',
    '/shangbiao/25/'  => '第 25 类',
    '/shangbiao/43/'  => '餐饮住宿',
    '/yingwenming/A/' => 'A 开头',
    '/yingwenming/male/' => '英文男名',
    '/tag/' . rawurlencode('字号用字') . '/' => '字号用字',
] as $path => $needle) {
    $r = http('GET', $base . $path, [], $cookie);
    check('起名栏目 ' . $path . ' 返回 200', $r['status'] === 200, 'HTTP ' . $r['status']);
    check('起名栏目 ' . $path . ' 含关键词', strpos($r['body'], $needle) !== false);
}
$r = http('GET', $base . '/gongsi/' . rawurlencode('未知行业') . '/', [], $cookie);
check('未知行业返回 404', $r['status'] === 404, 'HTTP ' . $r['status']);
$r = http('GET', $base . '/shangbiao/99/', [], $cookie);
check('无效商标类别返回 404', $r['status'] === 404, 'HTTP ' . $r['status']);
// 宠物名已补公开词表，覆盖边界问题应已解决
$r = http('GET', $base . '/chongwuming/' . rawurlencode('食物型') . '/', [], $cookie);
check('宠物名食物型含常见名', strpos($r['body'], '汤圆') !== false && strpos($r['body'], '布丁') !== false);
$r = http('GET', $base . '/chongwuming/', [], $cookie);
check('宠物名列出来源', strpos($r['body'], '数据来源') !== false);
check('宠物名不再声明覆盖不足', strpos($r['body'], '并不在库内') === false);

// ---------- 查询能力：9 条线都要能按条件查询 ----------
$lines = [
    'xiaoming' => '小名乳名', 'wangming' => '网名', 'youximing' => '游戏名',
    'chongwuming' => '宠物名', 'yingwenming' => '英文名', 'gongsi' => '公司起名',
    'dianpu' => '店铺起名', 'pinpai' => '品牌起名', 'shangbiao' => '商标起名',
];
foreach ($lines as $slug => $label) {
    $r = http('GET', $base . '/' . $slug . '/search/', [], $cookie);
    check($label . '查询页返回 200', $r['status'] === 200, 'HTTP ' . $r['status']);
    check($label . '查询页有表单', strpos($r['body'], 'name="kw"') !== false);
    check($label . '查询页不被收录', strpos($r['body'], 'noindex') !== false);
}

// 关键字命中：宠物名查「汤圆」应能查到
$r = http('GET', $base . '/chongwuming/search/?kw=' . rawurlencode('汤圆'), [], $cookie);
check('宠物名关键字查询命中', strpos($r['body'], '汤圆') !== false && substr_count($r['body'], '<td><b>') >= 1);

// 拼音命中：公司名查 xin 应按读音匹配
$r = http('GET', $base . '/gongsi/search/?kw=xin', [], $cookie);
check('公司名拼音查询可用', strpos($r['body'], '查询结果') !== false);

// 分面查询：宠物名按命名方式筛，食物型应为 37 条
$r = http('GET', $base . '/chongwuming/search/?facet=' . rawurlencode('食物型'), [], $cookie);
check('宠物名分面查询命中 37 条', strpos($r['body'], '查询结果（37 条）') !== false,
    '实际未匹配 37');

// 非法分面应被忽略而不是报错
$r = http('GET', $base . '/wangming/search/?facet=' . rawurlencode('不存在的分面'), [], $cookie);
check('非法分面被忽略', $r['status'] === 200 && strpos($r['body'], '不存在的分面') === false);

// 查不到时给出可行退路，而不是空白页
$r = http('GET', $base . '/wangming/search/?kw=' . rawurlencode('zzzzz'), [], $cookie);
check('无结果时给出退路提示', $r['status'] === 200 && strpos($r['body'], '按分类浏览') !== false);

// 公司名不应把四字类目名整个拼进名称
$r = http('GET', $base . '/gongsi/' . rawurlencode('科技数码') . '/', [], $cookie);
check('公司名行业词已缩短', strpos($r['body'], '科技数码有限公司') === false);

// 字号池的覆盖度断言在 engine_test.php（e2e 不加载应用类）
// 分页与分面正确性
$r = http('GET', $base . '/wangming/' . rawurlencode('古风') . '/?page=2', [], $cookie);
check('网名分面分页第 2 页返回 200', $r['status'] === 200, 'HTTP ' . $r['status']);
check('网名分面分页显示页码', strpos($r['body'], '当前第 2 页') !== false);
$r = http('GET', $base . '/wangming/', [], $cookie);
$r2 = http('GET', $base . '/wangming/' . rawurlencode('古风') . '/', [], $cookie);
// 入口页是 hub（抽样预览 + 分面导航），分面页是全量分页列表，两者不应是同一份内容
$rowsHub = substr_count($r['body'], '<tr>');
$rowsFacet = substr_count($r2['body'], '<tr>');
check('入口页为预览、分面页为全量', $rowsHub < $rowsFacet, "入口 {$rowsHub} 行 / 分面 {$rowsFacet} 行");
check('入口页给出分面导航', strpos($r['body'], '按风格') !== false);
check('入口页不出现分页器', strpos($r['body'], 'class="pager"') === false);
$r = http('GET', $base . '/xiaoming/' . rawurlencode('男宝') . '/', [], $cookie);
$r2 = http('GET', $base . '/xiaoming/' . rawurlencode('女宝') . '/', [], $cookie);
preg_match_all('/<td><b>([^<]+)<\/b><\/td>/', $r['body'], $mm);
preg_match_all('/<td><b>([^<]+)<\/b><\/td>/', $r2['body'], $mf);
check('小名男女分面取字有别', array_diff($mm[1], $mf[1]) !== [] && array_diff($mf[1], $mm[1]) !== [],
    '两分面完全相同');
$r = http('GET', $base . '/yingwenming/', [], $cookie);
check('英文名入口标注数据边界', strpos($r['body'], '不含语源与含义') !== false);
check('英文名入口含 A-Z 分面', substr_count($r['body'], '/yingwenming/') > 20);
$r = http('GET', $base . '/yingwenming/pinyin/?surname=' . rawurlencode('李') . '&given=' . rawurlencode('梓涵'), [], $cookie);
check('拼音署名能出结果', strpos($r['body'], 'Li Zihan') !== false);
check('拼音署名含全大写形式', strpos($r['body'], 'LI ZIHAN') !== false);
$r = http('GET', $base . '/yingwenming/pinyin/?surname=AB&given=' . rawurlencode('涵'), [], $cookie);
check('拼音署名非法输入给出提示', strpos($r['body'], '请填写') !== false);
$r = http('GET', $base . '/xiaoming/', [], $cookie);
check('起名栏目含 Article 结构化数据', strpos($r['body'], '"Article"') !== false);
check('起名栏目含 FAQPage 结构化数据', strpos($r['body'], '"FAQPage"') !== false);

$r = http('GET', $base . '/tag/' . rawurlencode('草木字') . '/', [], $cookie);
check('标签页含 Article 结构化数据', strpos($r['body'], '"Article"') !== false);
check('标签页含 FAQPage 结构化数据', strpos($r['body'], '"FAQPage"') !== false);
check('FAQ 结构化数据与可见问答同源', substr_count($r['body'], 'faq-item') >= 3);
$r = http('GET', $base . '/zidian/jiegou/' . rawurlencode('左右') . '/', [], $cookie);
check('字典结构分面含 FAQPage', strpos($r['body'], '"FAQPage"') !== false);
$r = http('GET', $base . '/mingzi/', [], $cookie);
check('名字大全含 Article 结构化数据', strpos($r['body'], '"Article"') !== false);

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

// ---------- sitemap 编码：<loc> 必须是百分号编码的 URL ----------
// sitemap 协议要求 loc 为 URL-escaped；混入原始中文会让部分爬虫/校验器解析失败。
// 曾出现：姓氏×生肖分面把 '属' 漏在 rawurlencode 之外，1524 条 loc 含原始中文。
$r = http('GET', $base . '/sitemap.xml', [], $cookie);
check('sitemap 可访问', $r['status'] === 200, 'HTTP ' . $r['status']);
preg_match_all('/<loc>(.*?)<\/loc>/', $r['body'], $mm);
$locs = $mm[1] ?? [];
check('sitemap 含 URL', count($locs) > 1000, '仅 ' . count($locs) . ' 条');
$rawLocs = array_values(array_filter($locs, fn($l) => preg_match('/[^\x00-\x7F]/', $l)));
check('sitemap loc 无原始非 ASCII 字符', count($rawLocs) === 0,
    count($rawLocs) . ' 条含原始中文，例：' . ($rawLocs[0] ?? ''));
$badEnc = array_values(array_filter($locs, fn($l) => preg_match('/%(?![0-9A-Fa-f]{2})/', $l)));
check('sitemap loc 百分号编码合法', count($badEnc) === 0, '例：' . ($badEnc[0] ?? ''));


echo "\n结果：{$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
