<?php include __DIR__ . '/../partials/breadcrumb.php'; ?>
<div class="card">
  <h1><?= e($meta['name']) ?></h1>
  <p class="muted"><?= e($meta['desc']) ?>（共 <?= (int) $total ?> 篇）</p>
  <?php if (!empty($meta['detail'])): ?>
    <p style="margin-top:12px"><?= e($meta['detail']) ?></p>
  <?php endif; ?>
</div>
<div class="grid grid-4">
  <?php foreach ($cats as $k => $c): ?>
    <a class="entry-card" href="<?= e(url('zhishi/c/' . $k . '/')) ?>"<?= $k === $key ? ' aria-current="page"' : '' ?>>
      <h3><?= e($c['name']) ?><?= $k === $key ? '<span class="muted">（当前）</span>' : '' ?></h3>
      <p><?= (int) ($counts[$k] ?? 0) ?> 篇</p>
    </a>
  <?php endforeach; ?>
</div>
<?php if ($articles): ?>
<div class="grid grid-3">
  <?php foreach ($articles as $a): ?>
    <a class="entry-card" href="<?= e(url('zhishi/' . rawurlencode($a['slug']) . '/')) ?>">
      <h3><?= e($a['title']) ?></h3>
      <p><?= e($a['summary']) ?></p>
    </a>
  <?php endforeach; ?>
</div>
<?php else: ?>
<div class="card"><p class="muted">该分类暂无文章。</p></div>
<?php endif; ?>
<?= pager_html($page, $pages, 'zhishi/c/' . $key . '/', []) ?>
