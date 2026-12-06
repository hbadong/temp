<?php /** @var string $content */ ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?= e($title ?? '安装向导') ?></title>
<link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
</head>
<body class="install-body">
<div class="install-shell">
  <header class="install-head">
    <strong><?= e(app('name')) ?></strong>
    <span>安装向导</span>
  </header>
  <?php if (!empty($step)): ?>
  <ol class="install-steps">
    <?php
    $labels = [1 => '环境检查', 2 => '数据库', 3 => '管理员', 4 => '完成'];
    foreach ($labels as $n => $label):
        $cls = $n < $step ? 'done' : ($n === $step ? 'now' : '');
    ?>
      <li class="<?= $cls ?>"><i><?= $n < $step ? '✓' : $n ?></i><?= e($label) ?></li>
    <?php endforeach; ?>
  </ol>
  <?php endif; ?>
  <main class="install-main">
    <?php if (!empty($error)): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <?= $content ?>
  </main>
  <footer class="install-foot">安装完成后请妥善保管后台账号，并及时删除或改名安装入口。</footer>
</div>
</body>
</html>
