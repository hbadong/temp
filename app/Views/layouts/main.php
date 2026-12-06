<?php
/** @var string $content */
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = '/' . trim(rawurldecode($path), '/');
/** 当前栏目，用于高亮导航与底部栏 */
$cur = '';
foreach ([
    'qiming/baobao' => 'baobao', 'qiming/bazi' => 'bazi', 'qiming/zhouyi' => 'zhouyi',
    'ceshi/xingming' => 'ceshi', 'zhishi' => 'zhishi', 'zi' => 'zi', 'search' => 'search',
] as $prefix => $key) {
    if (str_starts_with(ltrim($path, '/'), $prefix)) { $cur = $key; break; }
}
$navItems = [
    ['qiming/baobao/', '宝宝起名', 'baobao'],
    ['qiming/bazi/',   '八字起名', 'bazi'],
    ['qiming/zhouyi/', '周易起名', 'zhouyi'],
    ['ceshi/xingming/', '姓名测试', 'ceshi'],
    ['mingzi/',        '名字大全', 'mingzi'],
    ['zidian/',        '汉字大全', 'zidian'],
    ['shici/',         '诗词起名', 'shici'],
    ['chongming/',     '重名查询', 'chongming'],
    ['zhishi/',        '起名知识', 'zhishi'],
];
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#241c18">
<meta name="format-detection" content="telephone=no">
<?php
// 分页页（?p=N）原来与第 1 页共用同一 title，多页并列会形成重复标题。
// 从第 2 页起补上页码让每页标题有区分；深分页（>5）由下方规则置为 noindex。
$__pg = function_exists('page_no') ? page_no() : 1;
$__pgSuffix  = $__pg > 1 ? '（第' . $__pg . '页）' : '';
$__titleFull = ($title ?? app('name')) . $__pgSuffix;
$__descFull  = ($desc ?? app('name') . '：' . app('slogan')) . $__pgSuffix;
?>
<title><?= e($__titleFull) ?></title>
<meta name="description" content="<?= e($__descFull) ?>">
<meta name="keywords" content="<?= e($keywords ?? '起名,宝宝起名,八字起名,姓名测试,五行取名,五格数理,名字打分') ?>">
<?php
// 深分页（第 6 页起）不再单独收录：内容重复度高、收录价值低，白占抓取预算；
// 用 noindex,follow 保留链接跟随，蜘蛛仍能顺着走到更深的列表项。
if (empty($robots) && page_no() > 5) {
    $robots = 'noindex,follow';
}
?>
<?php if (!empty($robots)): ?><meta name="robots" content="<?= e($robots) ?>"><?php endif; ?>
<?php
// 分页页必须自指规范链接。canonical_path() 会丢掉查询串，
// 若不加处理，第 2 页起都会声明「第 1 页才是规范页」，深页因此不会被单独收录。
$__page = page_no();
if ($__page > 1) {
    $__q = $_GET;
    $__q['p'] = $__page;
    unset($__q['page']);
    ksort($__q);
    $canonical = site_url(ltrim(canonical_path($path), '/')) . '?' . http_build_query($__q);
} else {
    $canonical = site_url(ltrim(canonical_path($path), '/'));
}
?>
<link rel="canonical" href="<?= e($canonical) ?>">
<?php // 分页关系标注：视图按需设置 $pageRel = ['prev' => 相对路径, 'next' => 相对路径]
if (!empty($pageRel['prev'])): ?><link rel="prev" href="<?= e(site_url(ltrim($pageRel['prev'], '/'))) ?>">
<?php endif; ?>
<?php if (!empty($pageRel['next'])): ?><link rel="next" href="<?= e(site_url(ltrim($pageRel['next'], '/'))) ?>">
<?php endif; ?>
<meta property="og:type" content="<?= e($ogType ?? 'website') ?>">
<meta property="og:site_name" content="<?= e(app('name')) ?>">
<meta property="og:title" content="<?= e($__titleFull) ?>">
<meta property="og:description" content="<?= e($desc ?? app('name') . '：' . app('slogan')) ?>">
<meta property="og:url" content="<?= e($canonical) ?>">
<meta name="twitter:card" content="summary">
<link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
<?php
// 结构化数据：默认输出 WebSite + Organization，各页可通过 $jsonld 追加
$ld = [
    [
        '@context' => 'https://schema.org',
        '@type'    => 'WebSite',
        'name'     => app('name'),
        'url'      => site_url(),
        'potentialAction' => [
            '@type'       => 'SearchAction',
            'target'      => site_url('search/') . '?k={search_term_string}',
            'query-input' => 'required name=search_term_string',
        ],
    ],
    [
        '@context' => 'https://schema.org',
        '@type'    => 'Organization',
        'name'     => app('name'),
        'url'      => site_url(),
    ],
];
foreach (($jsonld ?? []) as $extra) {
    $ld[] = $extra;
}
if (!empty($breadcrumb)) {
    $items = [];
    $i = 1;
    foreach ($breadcrumb as $label => $href) {
        $items[] = ['@type' => 'ListItem', 'position' => $i++, 'name' => $label]
            + ($href ? ['item' => site_url(ltrim($href, '/'))] : []);
    }
    $ld[] = ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $items];
}
?>
<script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
</head>
<body>
<header class="site-header">
  <div class="wrap header-inner">
    <button class="nav-toggle" type="button" id="nav-toggle" aria-label="打开导航菜单" aria-expanded="false" aria-controls="site-nav">
      <span></span>
    </button>
    <a class="logo" href="<?= e(url('/')) ?>">
      <span class="logo-mark">名</span>
      <span class="logo-text"><?= e(app('name')) ?><em><?= e(app('slogan')) ?></em></span>
    </a>
    <nav class="nav" id="site-nav" aria-label="主导航">
      <?php foreach ($navItems as [$href, $label, $key]): ?>
        <a href="<?= e(url($href)) ?>"<?= $cur === $key ? ' class="active" aria-current="page"' : '' ?>><?= e($label) ?></a>
      <?php endforeach; ?>
      <form class="nav-search" action="<?= e(url('search/')) ?>" method="get" role="search">
        <label class="sr-only" for="nav-k">搜索汉字或释义</label>
        <input type="search" id="nav-k" name="k" placeholder="查字 / 拼音 / 释义" value="<?= e($kw ?? '') ?>">
        <button type="submit">搜索</button>
      </form>
    </nav>
    <form class="header-search" action="<?= e(url('search/')) ?>" method="get" role="search">
      <label class="sr-only" for="hd-k">搜索汉字或释义</label>
      <input type="search" id="hd-k" name="k" placeholder="查字 / 拼音 / 释义" value="<?= e($kw ?? '') ?>">
      <button type="submit">搜索</button>
    </form>
  </div>
</header>
<div class="nav-scrim" id="nav-scrim" hidden></div>

<main class="wrap main">
<?= $content ?>
</main>

<footer class="site-footer">
  <div class="wrap footer-inner">
    <div class="footer-col">
      <h4>起名服务</h4>
      <a href="<?= e(url('qiming/baobao/')) ?>">宝宝起名</a>
      <a href="<?= e(url('qiming/bazi/')) ?>">八字起名</a>
      <a href="<?= e(url('qiming/zhouyi/')) ?>">周易起名</a>
      <a href="<?= e(url('ceshi/xingming/')) ?>">姓名测试打分</a>
    </div>
    <div class="footer-col">
      <h4>起名工具</h4>
      <a href="<?= e(url('search/')) ?>">字库检索</a>
      <a href="<?= e(url('mingzi/')) ?>">名字大全</a>
      <a href="<?= e(url('chongming/')) ?>">重名查询</a>
      <a href="<?= e(url('zhishi/')) ?>">起名知识</a>
      <a href="<?= e(url('sitemap.xml')) ?>">网站地图</a>
    </div>
    <div class="footer-col">
      <h4>分类索引</h4>
      <a href="<?= e(url('zidian/')) ?>">汉字大全</a>
      <a href="<?= e(url('zidian/juhe/')) ?>">用字索引</a>
      <a href="<?= e(url('tag/')) ?>">标签聚合</a>
      <a href="<?= e(url('xiaoming/')) ?>">小名乳名</a>
      <a href="<?= e(url('wangming/')) ?>">网名</a>
      <a href="<?= e(url('yingwenming/')) ?>">英文名</a>
      <a href="<?= e(url('gongsi/')) ?>">公司起名</a>
      <a href="<?= e(url('dianpu/')) ?>">店铺起名</a>
      <a href="<?= e(url('shangbiao/')) ?>">商标起名</a>
      <a href="<?= e(url('xingshi/')) ?>">姓氏大全</a>
      <a href="<?= e(url('shici/')) ?>">诗词起名</a>
      <a href="<?= e(url('shengxiao/')) ?>">生肖起名</a>
      <a href="<?= e(url('wuxing/')) ?>">五行起名</a>
      <a href="<?= e(url('paihang/')) ?>">名字排行榜</a>
    </div>
    <div class="footer-col">
      <h4>关于本站</h4>
      <p class="muted">起名结果由本地字库与规则算法计算生成，属民俗文化参考，不构成命理结论或人生预测。所有结果可复现，不调用任何外部服务。</p>
      <a href="<?= e(url('about/')) ?>">方法与数据 →</a>
    </div>
  </div>
  <div class="wrap copyright">
    <span>© <?= date('Y') ?> <?= e(app('name')) ?></span>
    <span class="muted">结果由本地算法生成，仅供参考，不构成命理结论<?php if (app('beian')): ?>　备案号：<?= e(app('beian')) ?><?php endif; ?></span>
  </div>
</footer>

<nav class="tabbar" aria-label="快捷入口">
  <?php foreach ([
      ['qiming/baobao/', '宝', '起名', 'baobao'],
      ['qiming/bazi/',   '八', '八字', 'bazi'],
      ['ceshi/xingming/', '测', '测名', 'ceshi'],
      ['zhishi/',        '知', '知识', 'zhishi'],
  ] as [$href, $glyph, $label, $key]): ?>
    <a href="<?= e(url($href)) ?>"<?= $cur === $key ? ' class="active" aria-current="page"' : '' ?>>
      <b><?= e($glyph) ?></b><span><?= e($label) ?></span>
    </a>
  <?php endforeach; ?>
</nav>

<?php if (!in_array($cur, ['baobao', 'bazi', 'zhouyi', 'ceshi'], true)): ?>
<a class="fab" href="<?= e(url('qiming/baobao/')) ?>" aria-label="立即起名"><b>名</b>立即起名</a>
<?php endif; ?>

<script src="<?= e(url('assets/js/app.js')) ?>"></script>
<?php if (baidu_auto_push()): ?>
<?php // 百度自动推送：页面被访问时把当前 URL 直接提交给抓取队列，比等自然抓取快 ?>
<script>
(function () {
  var src = 'https:' === document.location.protocol
    ? 'https://zz.bdstatic.com/linksubmit/push.js'
    : 'http://push.zhanzhang.baidu.com/push.js';
  var bp = document.createElement('script');
  bp.src = src;
  var s = document.getElementsByTagName('script')[0];
  s.parentNode.insertBefore(bp, s);
})();
</script>
<?php endif; ?>
</body>
</html>
