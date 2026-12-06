<?php include __DIR__ . '/../partials/breadcrumb.php'; ?>
<div class="card">
  <h1><?= e($label) ?>名字大全</h1>
  <p class="muted">共 <?= (int) $total ?> 个名字，按综合评分从高到低排列；每个名字同时给出命理分与文化分，便于分开参考。</p>
  <div class="chips" style="margin-top:12px">
    <a class="tag<?= $gender === '' ? ' on' : '' ?>" href="<?= e(url('mingzi/')) ?>">全部</a>
    <a class="tag<?= $gender === 'm' ? ' on' : '' ?>" href="<?= e(url('mingzi/') . '?g=m') ?>">男孩</a>
    <a class="tag<?= $gender === 'f' ? ' on' : '' ?>" href="<?= e(url('mingzi/') . '?g=f') ?>">女孩</a>
    <a class="tag<?= $gender === 'u' ? ' on' : '' ?>" href="<?= e(url('mingzi/') . '?g=u') ?>">中性</a>
    <?php foreach (['金', '木', '水', '火', '土'] as $wx): ?>
      <a class="tag<?= $wuxing === $wx ? ' on' : '' ?>" href="<?= e(url('mingzi/') . '?wx=' . $wx . ($gender ? '&g=' . $gender : '')) ?>"><?= e($wx) ?></a>
    <?php endforeach; ?>
  </div>
</div>

<?php if (!$rows): ?>
  <div class="card"><p class="muted">没有符合条件的名字，试试放宽筛选条件。</p></div>
<?php else: ?>
<div class="entry-grid">
  <?php foreach ($rows as $r): ?>
    <a class="entry-card" href="<?= e(url('mingzi/' . (int) $r['id'] . '/')) ?>">
      <h3 style="margin-bottom:2px"><?= e($r['name']) ?></h3>
      <p class="muted"><?= e($r['pinyin']) ?> · <?= e($r['wuxing']) ?></p>
      <p class="muted">综合 <b><?= (int) $r['score'] ?></b> 分 · 命理 <?= (int) $r['metaphysics'] ?> · 文化 <?= (int) $r['culture'] ?></p>
    </a>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../partials/faq.php'; ?>

<?php
$pages = (int) ceil($total / max(1, $per));
if ($pages > 1):
    $qs = static function (int $p) use ($gender, $wuxing, $first) {
        $q = array_filter(['g' => $gender, 'wx' => $wuxing, 'f' => $first, 'p' => $p > 1 ? $p : null]);
        return url('mingzi/') . ($q ? '?' . http_build_query($q) : '');
    };
    // 分页关系标注：名单页是站内最大的分页栏目，声明页序便于爬虫按序抓取。
    $pageRel = [];
    if ($page > 1)      { $pageRel['prev'] = $qs($page - 1); }
    if ($page < $pages) { $pageRel['next'] = $qs($page + 1); }
?>
<div class="pager">
  <?php if ($page > 1): ?><a href="<?= e($qs($page - 1)) ?>">上一页</a><?php endif; ?>
  <?php for ($p = max(1, $page - 3); $p <= min($pages, $page + 3); $p++): ?>
    <?php if ($p === $page): ?><span class="cur"><?= $p ?></span>
    <?php else: ?><a href="<?= e($qs($p)) ?>"><?= $p ?></a><?php endif; ?>
  <?php endfor; ?>
  <?php if ($page < $pages): ?><a href="<?= e($qs($page + 1)) ?>">下一页</a><?php endif; ?>
</div>
<?php endif; ?>
