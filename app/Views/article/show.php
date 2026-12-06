<?php include __DIR__ . '/../partials/breadcrumb.php'; ?>
<div class="card">
  <h1><?= e($row['title']) ?></h1>
  <p class="muted">
    <?php if ($catKey !== ''): ?>
      <a href="<?= e(url('zhishi/c/' . $catKey . '/')) ?>"><?= e($catName) ?></a> ·
    <?php endif; ?>
    <?= e((string) $row['created_at']) ?> · 阅读 <?= (int) $row['views'] ?>
  </p>
  <div class="prose"><?= prose((string) $row['content']) ?></div>
</div>
<?php if ($related): ?>
<div class="card">
  <h3>继续阅读</h3>
  <?php foreach ($related as $r): ?>
    <p style="margin:0 0 6px"><a href="<?= e(url('zhishi/' . rawurlencode($r['slug']) . '/')) ?>"><?= e($r['title']) ?></a></p>
  <?php endforeach; ?>
</div>
<?php endif; ?>
