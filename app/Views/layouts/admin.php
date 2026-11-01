<?php /** @var string $content */ ?>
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
<header class="admin-header">
  <div class="wrap admin-header-inner">
    <strong><?= e(app('name')) ?> · 管理后台</strong>
    <nav>
      <a href="<?= e(url('admin/')) ?>">仪表盘</a>
      <a href="<?= e(url('admin/orders/')) ?>">订单</a>
      <a href="<?= e(url('admin/chars/')) ?>">字库</a>
      <a href="<?= e(url('admin/articles/')) ?>">文章</a>
      <a href="<?= e(url('admin/keywords/')) ?>">搜索词</a>
      <a href="<?= e(url('admin/logout')) ?>" class="danger">退出</a>
    </nav>
  </div>
</header>
<main class="wrap admin-main"><?= $content ?></main>
</body>
</html>
