<?php
/**
 * 唯一入口（前端控制器）。
 * 生产部署：把 Web 根指向 public/，并按 .htaccess / nginx.conf 做重写。
 */
require __DIR__ . '/../app/bootstrap.php';

// PHP 内置开发服务器：已存在的静态文件直接由服务器返回，不进路由
if (PHP_SAPI === 'cli-server') {
    $file = realpath(__DIR__ . parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
    if ($file !== false && is_file($file) && strpos($file, __DIR__) === 0) {
        return false;
    }
}

$router = new Router();

$home = new HomeController();
$qiming = new QimingController();
$result = new ResultController();
$name = new NameController();
$char = new CharController();
$article = new ArticleController();
$search = new SearchController();
$sitemap = new SitemapController();
$chongming = new ChongmingController();
$admin = new AdminController();
$robots = new RobotsController();
$taxonomy = new TaxonomyController();
$about = new AboutController();
$zhaohui = new ZhaohuiController();
$install = new InstallController();

// 首页
$router->get('/', fn() => $home->index());
$router->get('/about/', fn() => $about->index());
$router->get('/about/compare/', fn() => $about->compare());

// 起名入口
$router->get('/qiming/baobao/', fn() => $qiming->form('bbqm'));
$router->get('/qiming/bazi/', fn() => $qiming->form('bzqm'));
$router->get('/qiming/zhouyi/', fn() => $qiming->form('zyqm'));
$router->get('/ceshi/xingming/', fn() => $qiming->form('xmpd'));
$router->post('/api/qiming', fn() => $qiming->submit());

// 结果与支付
$router->get('/jieguo/{order_no}/', fn($p) => $result->show($p));
$router->get('/jieguo/{order_no}/export', fn($p) => $result->export($p));
$router->post('/api/pay/qrcode', fn() => $result->qrcode());
$router->get('/api/pay/status/{order_no}', fn($p) => $result->status($p));
$router->get('/pay/gateway/{order_no}', fn($p) => $result->gateway($p));
$router->get('/pay/mock/{order_no}', fn($p) => $result->mockPay($p));
$router->post('/api/pay/mock-confirm', fn() => $result->mockConfirm());
$router->post('/api/pay/notify', fn() => $result->notify());

// SEO 页面
$router->get('/robots.txt', fn() => $robots->txt());
$router->get('/sitemap.xml', fn() => $sitemap->xml());
$router->get('/mingzi/', fn() => $name->index());
$router->get('/xingshi/{surname}/', fn($p) => $name->surname($p));
$router->get('/zhaohui/', fn() => $zhaohui->index());
$router->post('/zhaohui/find', fn() => $zhaohui->find());
$router->get('/chongming/', fn() => $chongming->index());
$router->post('/api/chongming', fn() => $chongming->query());
$router->get('/mingzi/{id}/', fn($p) => $name->show($p));
$router->get('/zi/{char}/', fn($p) => $char->show($p));
$router->get('/zhishi/', fn() => $article->index());
$router->get('/zhishi/c/{key}/', fn($p) => $article->category($p));
$router->get('/zhishi/{slug}/', fn($p) => $article->show($p));
$router->get('/search/', fn() => $search->index());

// SEO 矩阵栏目页（对标市面起名网站的信息架构）
$router->get('/zidian/', fn() => $taxonomy->zidian());
$router->get('/zidian/juhe/', fn() => $taxonomy->juhe());
// 网红字无 value 段，单列一条路由
$router->get('/zidian/wanghong/', fn($p) => $taxonomy->zidianFacet(['facet' => 'wanghong', 'value' => '']));
$router->get('/zidian/{facet}/{value}/', fn($p) => $taxonomy->zidianFacet($p));
$brand = new BrandController();
foreach (['xiaoming', 'wangming', 'youximing', 'chongwuming', 'gongsi', 'dianpu', 'pinpai'] as $__line) {
    $router->get('/' . $__line . '/', fn() => $brand->line(['line' => $__line]));
    // 查询页要排在 {facet} 之前，否则 /xxx/search/ 会被当成一个分面值
    $router->get('/' . $__line . '/search/', fn() => $brand->search(['line' => $__line]));
    $router->get('/' . $__line . '/{facet}/', fn($p) => $brand->line($p + ['line' => $__line]));
}
$router->get('/yingwenming/search/', fn() => $brand->search(['line' => 'yingwenming']));
$router->get('/yingwenming/', fn() => $brand->englishHub());
$router->get('/yingwenming/pinyin/', fn() => $brand->pinyinTool());
$router->get('/yingwenming/{facet}/', fn($p) => $brand->englishFacet($p));
$router->get('/shangbiao/search/', fn() => $brand->search(['line' => 'shangbiao']));
$router->get('/shangbiao/', fn() => $brand->trademark([]));
$router->get('/shangbiao/{cls}/', fn($p) => $brand->trademark($p));
$router->get('/tag/', fn() => $taxonomy->tagIndex());
$router->get('/tag/{slug}/', fn($p) => $taxonomy->tagShow($p));
$router->get('/xingshi/', fn() => $taxonomy->xingshi());
$router->get('/shici/', fn() => $taxonomy->shici());
$router->get('/shici/{cat}/', fn($p) => $taxonomy->shici($p));
$router->get('/shengxiao/', fn() => $taxonomy->shengxiao());
$router->get('/shengxiao/{sx}/', fn($p) => $taxonomy->shengxiao($p));
$router->get('/shengxiao/{sx}/{sex}/', fn($p) => $taxonomy->shengxiao($p));
$router->get('/wuxing/', fn() => $taxonomy->wuxing());
$router->get('/wuxing/{wx}/', fn($p) => $taxonomy->wuxing($p));
$router->get('/wuxing/{wx}/{sex}/', fn($p) => $taxonomy->wuxing($p));
// 年份层：2026年宝宝取名 / 2026年男宝宝取名
$router->get('/nianfen/', fn() => $taxonomy->nianfen());
$router->get('/nianfen/{year}/', fn($p) => $taxonomy->nianfen($p));
$router->get('/nianfen/{year}/{sex}/', fn($p) => $taxonomy->nianfen($p));
// 姓氏组合分面：李姓男孩名字 / 李姓属龙名字 / 李姓缺木名字
$router->get('/xingshi/{surname}/{facet}/', fn($p) => $name->surnameFacet($p));
$router->get('/paihang/', fn() => $taxonomy->paihang());

// 安装向导（未安装时使用；已安装则由 install.lock 拦住）
$router->get('/install/', fn() => $install->index());
$router->get('/install/database', fn() => $install->databaseForm());
$router->post('/install/database', fn() => $install->databaseSave());
$router->get('/install/admin', fn() => $install->adminForm());
$router->post('/install/admin', fn() => $install->adminSave());
$router->get('/install/done', fn() => $install->done());

// 后台
$router->get('/admin/login', fn() => $admin->loginForm());
$router->post('/admin/login', fn() => $admin->login());
$router->get('/admin/logout', fn() => $admin->logout());
$router->get('/admin/', fn() => $admin->dashboard());
$router->get('/admin/orders/', fn() => $admin->orders());
$router->get('/admin/orders/export', fn() => $admin->ordersExport());
$router->post('/admin/orders/status', fn() => $admin->orderStatus());
$router->get('/admin/chars/', fn() => $admin->chars());
$router->get('/admin/char/{id}/', fn($p) => $admin->charEdit($p));
$router->post('/admin/char/save', fn() => $admin->charSave());
$router->post('/admin/char/status', fn() => $admin->charStatus());
$router->get('/admin/articles/', fn() => $admin->articles());
$router->get('/admin/article/{id}/', fn($p) => $admin->articleEdit($p));
$router->post('/admin/article/save', fn() => $admin->articleSave());
$router->post('/admin/article/delete', fn() => $admin->articleDelete());
$router->get('/admin/keywords/', fn() => $admin->keywords());
$router->get('/admin/keywords/export', fn() => $admin->keywordsExport());
$router->post('/admin/orders/cleanup', fn() => $admin->orderCleanup());
$router->get('/admin/profile/', fn() => $admin->profileForm());
$router->post('/admin/profile/save', fn() => $admin->profileSave());
$router->get('/admin/system/', fn() => $admin->system());
$router->post('/admin/system/check', fn() => $admin->checkUpdate());
$router->post('/admin/system/upgrade', fn() => $admin->upgrade());
$router->post('/admin/system/baidu-push', fn() => $admin->baiduPush());

// 兼容直接访问 index.php
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$base = parse_url(app('base_url', ''), PHP_URL_PATH) ?: '';
if ($base !== '' && strpos($path, $base) === 0) {
    $path = substr($path, strlen($base));
}
// ---- 整页输出缓存 ----
// 命中就直接返回，连路由分发与数据库连接都不进。私有与接口路径由 PageCache 内部排除。
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$query  = (string) ($_SERVER['QUERY_STRING'] ?? '');

$cached = PageCache::fetch($method, $path, $query);
if ($cached !== null) {
    header('X-Page-Cache: HIT');
    echo $cached;
    exit;
}

ob_start();
$router->dispatch($method, $path);
$body = (string) ob_get_clean();

if (PageCache::store($method, $path, $query, $body)) {
    header('X-Page-Cache: MISS');
}
echo $body;
