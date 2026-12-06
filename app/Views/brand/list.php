<div class="breadcrumb">
  <?php $i = 0; foreach ($breadcrumb as $label => $href): $i++; ?>
    <?= $i > 1 ? ' / ' : '' ?><?= $href === '' ? e($label) : '<a href="' . e(url($href)) . '">' . e($label) . '</a>' ?>
  <?php endforeach; ?>
</div>

<div class="card">
  <h1><?= e($h1) ?></h1>
  <p class="muted"><?= e($lead) ?></p>
  <p class="muted">共 <b><?= (int) $total ?></b> 条候选<?= ($total > $per && empty($no_pager)) ? '，当前第 ' . (int) $page . ' 页 / 共 ' . (int) ceil($total / max(1, $per)) . ' 页' : '' ?>。</p>
</div>

<?php if (!empty($facets)): ?>
  <div class="card">
    <h2><?= e($facet_title ?: '二级分面') ?></h2>
    <p class="chips">
      <?php foreach ($facets as $f): ?>
        <?php if (!empty($f['active'])): ?>
          <span class="tag tag-on"><?= e($f['label']) ?></span>
        <?php else: ?>
          <a class="tag" href="<?= e(url(ltrim($f['url'], '/'))) ?>"><?= e($f['label']) ?><?= isset($f['meta']) ? ' <span class="muted">' . e($f['meta']) . '</span>' : '' ?></a>
        <?php endif; ?>
      <?php endforeach; ?>
    </p>
  </div>
<?php endif; ?>

<?php if (!empty($preview) && !empty($search_url)): ?>
  <div class="card">
    <h2>条件查询</h2>
    <p class="muted">心里已经有具体的字或音？<a href="<?= e(url(ltrim($search_url, '/'))) ?>">直接查询</a>比一层层翻分类快——
      支持按关键字（汉字或拼音）、分类和字数筛选。</p>
  </div>
<?php endif; ?>

<div class="card">
  <table class="table">
    <thead><tr><th style="width:150px">名称</th><th style="width:140px">拼音</th><th>取字依据</th></tr></thead>
    <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><b><?= e($r['name']) ?></b></td>
          <td class="muted"><?= e($r['pinyin']) ?></td>
          <td class="muted"><?= e($r['note']) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php
$pages = (int) ceil($total / max(1, $per));
$link = fn($n) => url(ltrim($base_url, '/')) . ($n > 1 ? '?page=' . $n : '');
if ($pages > 1 && empty($no_pager) && isset($link)) {
    $pageRel = [];
    if ($page > 1)      { $pageRel['prev'] = $link($page - 1); }
    if ($page < $pages) { $pageRel['next'] = $link($page + 1); }
}
if ($pages > 1 && empty($no_pager)):
?>
  <div class="pager">
    <?php if ($page > 1): ?><a href="<?= e($link($page - 1)) ?>">上一页</a><?php endif; ?>
    <?php for ($p = max(1, $page - 3); $p <= min($pages, $page + 3); $p++): ?>
      <?php if ($p === $page): ?><span class="cur"><?= $p ?></span>
      <?php else: ?><a href="<?= e($link($p)) ?>"><?= $p ?></a><?php endif; ?>
    <?php endfor; ?>
    <?php if ($page < $pages): ?><a href="<?= e($link($page + 1)) ?>">下一页</a><?php endif; ?>
  </div>
<?php endif; ?>

<?php if (!empty($sources)): ?>
  <div class="card">
    <h2>数据来源</h2>
    <ul class="muted">
      <?php foreach ($sources as $s): ?><li><?= e($s) ?></li><?php endforeach; ?>
    </ul>
    <p class="muted">站内只做归并与分类，未新增杜撰的名字。</p>
  </div>
<?php endif; ?>

<?php include __DIR__ . '/../partials/faq.php'; ?>

<?php if (!empty($related)): ?>
  <div class="card">
    <h2>相关栏目</h2>
    <p class="chips">
      <?php foreach ($related as $r): ?>
        <a class="tag" href="<?= e(url(ltrim($r['url'], '/'))) ?>"><?= e($r['label']) ?></a>
      <?php endforeach; ?>
    </p>
  </div>
<?php endif; ?>
