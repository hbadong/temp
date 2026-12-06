<?php
/** @var string $content */
/** @var string|null $title */

// 当前后台路径：去掉部署子目录前缀后统一成 /xxx/ 形式，用于导航高亮
$cur = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$base = parse_url((string) app('base_url', ''), PHP_URL_PATH) ?: '';
if ($base !== '' && str_starts_with($cur, $base)) {
    $cur = substr($cur, strlen($base));
}
$cur = '/' . trim($cur, '/') . '/';

// 导航只读更新检查的缓存结论，不在这里发起外部请求
$updPeek = Updater::peek();
$hasUpdate = is_array($updPeek) && !empty($updPeek['has_update']);

$navGroups = [
    ['label' => null, 'items' => [
        ['t' => '仪表盘', 'u' => 'admin/', 'm' => ['/admin/'], 'icon' => '▦'],
    ]],
    ['label' => '内容管理', 'items' => [
        ['t' => '字库管理', 'u' => 'admin/chars/',   'm' => ['/admin/chars/', '/admin/char/'],   'icon' => '字'],
        ['t' => '文章管理', 'u' => 'admin/articles/', 'm' => ['/admin/articles/', '/admin/article/'], 'icon' => '文'],
    ]],
    ['label' => '交易中心', 'items' => [
        ['t' => '订单管理', 'u' => 'admin/orders/', 'm' => ['/admin/orders/'], 'icon' => '单'],
    ]],
    ['label' => '运营分析', 'items' => [
        ['t' => '搜索词分析', 'u' => 'admin/keywords/', 'm' => ['/admin/keywords/'], 'icon' => '搜'],
    ]],
    ['label' => '系统', 'items' => [
        ['t' => '账号设置',   'u' => 'admin/profile/', 'm' => ['/admin/profile/'], 'icon' => '户'],
        ['t' => '系统与升级', 'u' => 'admin/system/',  'm' => ['/admin/system/'],  'icon' => '升', 'dot' => $hasUpdate],
    ]],
];

// 仪表盘只做精确匹配，否则 /admin/ 会作为前缀点亮所有子页面
$isActive = static function (array $patterns) use ($cur): bool {
    foreach ($patterns as $p) {
        if ($cur === $p) {
            return true;
        }
        if ($p !== '/admin/' && str_starts_with($cur, $p)) {
            return true;
        }
    }
    return false;
};
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?= e($title ?? '后台') ?></title>
<link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
</head>
<body class="admin-body">
<div class="admin-shell">
  <aside class="admin-side">
    <div class="admin-brand">
      <strong><?= e(app('name')) ?></strong>
      <span>管理后台</span>
    </div>
    <nav class="admin-nav">
      <?php foreach ($navGroups as $g): ?>
        <?php if (!empty($g['label'])): ?><div class="admin-nav-label"><?= e($g['label']) ?></div><?php endif; ?>
        <?php foreach ($g['items'] as $it): ?>
          <a href="<?= e(url($it['u'])) ?>" class="<?= $isActive($it['m']) ? 'active' : '' ?>">
            <i class="admin-nav-icon"><?= e($it['icon']) ?></i>
            <span><?= e($it['t']) ?></span>
            <?php if (!empty($it['dot'])): ?><b class="admin-nav-dot" title="有新版本可用"></b><?php endif; ?>
          </a>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </nav>
    <div class="admin-side-foot">
      <a href="<?= e(url('/')) ?>" target="_blank">查看站点 ↗</a>
    </div>
  </aside>
  <div class="admin-content">
    <header class="admin-topbar">
      <div class="admin-crumb"><?= e($title ?? '后台') ?></div>
      <div class="admin-user">
        <span class="admin-user-name"><?= e((string) ($_SESSION['admin_name'] ?? '管理员')) ?></span>
        <a href="<?= e(url('admin/profile/')) ?>">账号设置</a>
        <a href="<?= e(url('admin/logout')) ?>" class="danger">退出</a>
      </div>
    </header>
    <main class="admin-main">
      <?php if ($hasUpdate): ?>
        <div class="alert alert-info">
          发现新版本：远端最新提交 <code><?= e((string) ($updPeek['remote']['short'] ?? '')) ?></code>
          —— <a href="<?= e(url('admin/system/')) ?>">前往系统与升级查看</a>
        </div>
      <?php endif; ?>
      <?= $content ?>
    </main>
  </div>
</div>
</body>
</html>
