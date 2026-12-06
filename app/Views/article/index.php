<?php
if (isset($pages, $page) && $pages > 1) {
    $pageRel = [];
    if ($page > 1)      { $pageRel['prev'] = 'zhishi/?p=' . ($page - 1); }
    if ($page < $pages) { $pageRel['next'] = 'zhishi/?p=' . ($page + 1); }
}
?>
<?php include __DIR__ . '/../partials/breadcrumb.php'; ?>
<div class="card">
  <h1>起名知识</h1>
  <p class="muted">排盘、五行、五格、笔画口径等基础问题的说明，按主题分成四类。</p>
</div>
<div class="grid grid-4">
  <?php foreach ($cats as $key => $c): ?>
    <a class="entry-card" href="<?= e(url('zhishi/c/' . $key . '/')) ?>">
      <h3><?= e($c['name']) ?><span class="muted">（<?= (int) ($counts[$key] ?? 0) ?> 篇）</span></h3>
      <p><?= e($c['desc']) ?></p>
    </a>
  <?php endforeach; ?>
</div>
<div class="grid grid-3">
  <?php foreach ($articles as $a): ?>
    <a class="entry-card" href="<?= e(url('zhishi/' . rawurlencode($a['slug']) . '/')) ?>">
      <h3><?= e($a['title']) ?></h3>
      <p><?= e($a['summary']) ?></p>
      <?php if (!empty($cats[$a['category']])): ?>
        <span class="muted"><?= e($cats[$a['category']]['name']) ?></span>
      <?php endif; ?>
    </a>
  <?php endforeach; ?>
</div>
<?= pager_html($page, $pages, 'zhishi/', []) ?>
