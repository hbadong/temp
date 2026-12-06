<?php include __DIR__ . '/../partials/breadcrumb.php'; ?>
<div class="card">
  <h1><?= e($surname) ?>姓宝宝起名</h1>
  <?php if ($row): ?>
    <p class="muted">拼音：<?= e($row['pinyin']) ?> · 康熙笔画：<?= e($row['strokes']) ?> · <?= (int) $row['type'] === 2 ? '复姓' : '单姓' ?></p>
    <?php if (!empty($row['origin'])): ?>
      <div class="prose"><?= nl2br(e($row['origin'])) ?></div>
    <?php endif; ?>
  <?php else: ?>
    <p class="muted">该姓氏的笔画数据暂未收录，五格数理无法计算，其余维度照常评分。</p>
  <?php endif; ?>
  <p style="margin-top:16px"><a class="btn" href="<?= e(url('qiming/baobao/') . '?surname=' . rawurlencode($surname)) ?>">用<?= e($surname) ?>姓生成名字</a></p>
</div>

<?php if ($names): ?>
<div class="card">
  <h2><?= e($surname) ?>姓高分名字推荐</h2>
  <div class="entry-grid">
    <?php foreach ($names as $r): ?>
      <a class="entry-card" href="<?= e(url('mingzi/' . (int) $r['id'] . '/')) ?>">
        <h3 style="margin-bottom:2px"><?= e($r['name']) ?></h3>
        <p class="muted"><?= e($r['pinyin']) ?> · <?= e($r['wuxing']) ?> · <?= (int) $r['score'] ?> 分</p>
      </a>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<?php if (!empty($facets)): ?>
<div class="card">
  <h2><?= e($surname) ?>姓分维度起名</h2>
  <p class="muted">按性别、五行、生肖进一步筛选，每个分面都是独立页面，可直接点进去看对应名字。</p>
  <div class="chips">
    <?php foreach ($facets as $f): ?>
      <a class="tag" href="<?= e(url($f['url'])) ?>"><?= e($f['label']) ?></a>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<?php if (!empty($otherSurnames)): ?>
<div class="card">
  <h2>其他姓氏</h2>
  <div class="surname-grid">
    <?php foreach ($otherSurnames as $o): ?>
      <a href="<?= e(url('xingshi/' . rawurlencode($o['surname']) . '/')) ?>"><?= e($o['surname']) ?></a>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../partials/faq.php'; ?>
