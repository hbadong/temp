<div class="breadcrumb"><a href="<?= e(url('/')) ?>">首页</a> / <a href="<?= e(url('zhishi/')) ?>">起名知识</a> / <?= e($row['title']) ?></div>
<div class="card">
  <h1><?= e($row['title']) ?></h1>
  <p class="muted"><?= e((string) $row['created_at']) ?> · 阅读 <?= (int) $row['views'] ?></p>
  <div class="prose"><?= nl2br(e((string) $row['content'])) ?></div>
</div>
<?php if ($related): ?>
<div class="card">
  <h3>继续阅读</h3>
  <?php foreach ($related as $r): ?>
    <p style="margin:0 0 6px"><a href="<?= e(url('zhishi/' . rawurlencode($r['slug']) . '/')) ?>"><?= e($r['title']) ?></a></p>
  <?php endforeach; ?>
</div>
<?php endif; ?>
