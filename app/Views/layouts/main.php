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
<title><?= e($title ?? app('name')) ?></title>
<meta name="description" content="<?= e($desc ?? app('name') . '：' . app('slogan')) ?>">
<meta name="keywords" content="起名,宝宝起名,八字起名,姓名测试,五行取名,五格数理">
<?php if (!empty($robots)): ?><meta name="robots" content="<?= e($robots) ?>"><?php endif; ?>
<link rel="canonical" href="<?= e(url(ltrim($path, '/'))) ?>">
<link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
</head>
<body>
<div class="notice-bar">
  <div class="wrap notice-inner">
    <span class="notice-tag">说明</span>
    <p class="notice-text">结果由本站本地字库与规则算法计算，<b>不调用任何外部服务</b>，同一输入可复现。</p>
    <div class="notice-hot">
      <span class="nh-label">热门字</span>
      <a href="<?= e(url('zi/%E6%A2%93/')) ?>">梓</a>
      <a href="<?= e(url('zi/%E6%B2%90/')) ?>">沐</a>
      <a href="<?= e(url('zi/%E6%B6%B5/')) ?>">涵</a>
      <a href="<?= e(url('zi/%E6%A1%90/')) ?>">桐</a>
      <a href="<?= e(url('zi/%E6%98%8A/')) ?>">昊</a>
    </div>
  </div>
</div>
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
      <a href="<?= e(url('zhishi/')) ?>">起名知识</a>
      <a href="<?= e(url('sitemap.xml')) ?>">网站地图</a>
    </div>
    <div class="footer-col">
      <h4>关于本站</h4>
      <p class="muted">起名结果由本地字库与规则算法计算生成，属民俗文化参考，不构成命理结论或人生预测。所有结果可复现，不调用任何外部服务。</p>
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
</body>
</html>
