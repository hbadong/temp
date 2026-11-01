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
$admin = new AdminController();

// 首页
$router->get('/', fn() => $home->index());

// 起名入口
$router->get('/qiming/baobao/', fn() => $qiming->form('bbqm'));
$router->get('/qiming/bazi/', fn() => $qiming->form('bzqm'));
$router->get('/qiming/zhouyi/', fn() => $qiming->form('zyqm'));
$router->get('/ceshi/xingming/', fn() => $qiming->form('xmpd'));
$router->post('/api/qiming', fn() => $qiming->submit());

// 结果与支付
$router->get('/jieguo/{order_no}/', fn($p) => $result->show($p));
$router->post('/api/pay/qrcode', fn() => $result->qrcode());
$router->get('/api/pay/status/{order_no}', fn($p) => $result->status($p));
$router->get('/pay/mock/{order_no}', fn($p) => $result->mockPay($p));
$router->post('/api/pay/mock-confirm', fn() => $result->mockConfirm());
$router->post('/api/pay/notify', fn() => $result->notify());

// SEO 页面
$router->get('/mingzi/{id}/', fn($p) => $name->show($p));
$router->get('/zi/{char}/', fn($p) => $char->show($p));
$router->get('/zhishi/', fn() => $article->index());
$router->get('/zhishi/{slug}/', fn($p) => $article->show($p));
$router->get('/search/', fn() => $search->index());
$router->get('/sitemap.xml', fn() => $sitemap->xml());

// 后台
$router->get('/admin/login', fn() => $admin->loginForm());
$router->post('/admin/login', fn() => $admin->login());
$router->get('/admin/logout', fn() => $admin->logout());
$router->get('/admin/', fn() => $admin->dashboard());
$router->get('/admin/orders/', fn() => $admin->orders());
$router->get('/admin/chars/', fn() => $admin->chars());
$router->get('/admin/articles/', fn() => $admin->articles());
$router->get('/admin/article/{id}/', fn($p) => $admin->articleEdit($p));
$router->post('/admin/article/save', fn() => $admin->articleSave());
$router->get('/admin/keywords/', fn() => $admin->keywords());

// 兼容直接访问 index.php
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$base = parse_url(app('base_url', ''), PHP_URL_PATH) ?: '';
if ($base !== '' && strpos($path, $base) === 0) {
    $path = substr($path, strlen($base));
}
$router->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', $path);
