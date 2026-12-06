<?php include __DIR__ . '/../partials/breadcrumb.php'; ?>
<div class="card">
  <h1 style="font-size:26px"><?= e($row['name']) ?></h1>
  <p class="muted">拼音：<?= e($row['pinyin']) ?> · 五行：<?= e($row['wuxing']) ?> · 综合评分：<b><?= (int) $row['score'] ?> 分</b></p>
  <div class="prose"><?= nl2br(e((string) $row['summary'])) ?></div>
  <p style="margin-top:18px"><a class="btn" href="<?= e(url('ceshi/xingming/')) ?>">给你的名字也打个分</a></p>
</div>
<?php if (!empty($relBlocks)): ?>
<?php foreach ($relBlocks as $blk): ?>
<div class="card">
  <h2><?= e($blk['title']) ?></h2>
  <?php if (!empty($blk['lead'])): ?><p class="muted"><?= e($blk['lead']) ?></p><?php endif; ?>
  <div class="grid grid-4">
    <?php foreach ($blk['rows'] as $r): ?>
      <a class="entry-card" href="<?= e(url('mingzi/' . (int) $r['id'] . '/')) ?>">
        <h3 style="margin-bottom:2px"><?= e($r['name']) ?></h3>
        <p class="muted"><?= e($r['wuxing']) ?> · <?= (int) $r['score'] ?> 分</p>
      </a>
    <?php endforeach; ?>
  </div>
</div>
<?php endforeach; ?>
<?php endif; ?>
<div class="card">
  <h2>相关栏目</h2>
  <div class="chips">
    <a class="tag" href="<?= e(url('mingzi/')) ?>">名字大全</a>
    <a class="tag" href="<?= e(url('zidian/')) ?>">汉字大全</a>
    <a class="tag" href="<?= e(url('xingshi/')) ?>">姓氏大全</a>
    <a class="tag" href="<?= e(url('paihang/')) ?>">名字排行榜</a>
  </div>
</div>
