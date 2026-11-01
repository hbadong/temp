<div class="breadcrumb"><a href="<?= e(url('/')) ?>">首页</a> / 名字详情</div>
<div class="card">
  <h1 style="font-size:26px"><?= e($row['name']) ?></h1>
  <p class="muted">拼音：<?= e($row['pinyin']) ?> · 五行：<?= e($row['wuxing']) ?> · 综合评分：<b><?= (int) $row['score'] ?> 分</b></p>
  <div class="prose"><?= nl2br(e((string) $row['summary'])) ?></div>
  <p style="margin-top:18px"><a class="btn" href="<?= e(url('ceshi/xingming/')) ?>">给你的名字也打个分</a></p>
</div>
<?php if ($related): ?>
<div class="card">
  <h2>相近风格的名字</h2>
  <div class="grid grid-4">
    <?php foreach ($related as $r): ?>
      <a class="entry-card" href="<?= e(url('mingzi/' . (int) $r['id'] . '/')) ?>">
        <h3 style="margin-bottom:2px"><?= e($r['name']) ?></h3>
        <p class="muted"><?= e($r['wuxing']) ?> · <?= (int) $r['score'] ?> 分</p>
      </a>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>
