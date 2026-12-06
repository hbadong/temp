<div class="breadcrumb">
  <?php $i = 0; foreach ($breadcrumb as $label => $href): $i++; ?>
    <?= $i > 1 ? ' / ' : '' ?><?= $href === '' ? e($label) : '<a href="' . e(url($href)) . '">' . e($label) . '</a>' ?>
  <?php endforeach; ?>
</div>

<div class="card">
  <h1><?= e($h1) ?></h1>
  <p class="muted"><?= e($lead) ?></p>
  <?php if (isset($total)): ?>
    <p class="muted">共 <b><?= (int) $total ?></b> 条<?= isset($per) && $total > $per ? '，当前第 ' . (int) $page . ' 页' : '' ?>。</p>
  <?php endif; ?>
</div>

<?php if ($kind === 'char'): ?>
  <div class="entry-grid">
    <?php foreach ($chars as $c): ?>
      <a class="entry-card" href="<?= e(url('zi/' . rawurlencode($c['char']) . '/')) ?>">
        <h3 style="margin-bottom:2px"><?= e($c['char']) ?> <span class="muted" style="font-size:13px"><?= e($c['pinyin']) ?></span></h3>
        <p class="muted">
          <span class="wx-pill"><?= e($c['wuxing']) ?></span>
          <?= (int) $c['kangxi_strokes'] ?> 画 · <?= e($c['radical']) ?>部
        </p>
        <?php if (!empty($c['imagery'])): ?><p class="muted"><?= e($c['imagery']) ?></p><?php endif; ?>
      </a>
    <?php endforeach; ?>
  </div>

<?php elseif ($kind === 'charpair'): ?>
  <?php foreach ($groups as $g): ?>
    <div class="section">
      <div class="section-head"><h2><?= e($g['title']) ?></h2></div>
      <?php if (!$g['chars']): ?>
        <div class="card"><p class="muted">字库中暂无对应部首的收录字。</p></div>
      <?php else: ?>
        <div class="entry-grid">
          <?php foreach ($g['chars'] as $c): ?>
            <a class="entry-card" href="<?= e(url('zi/' . rawurlencode($c['char']) . '/')) ?>">
              <h3 style="margin-bottom:2px"><?= e($c['char']) ?> <span class="muted" style="font-size:13px"><?= e($c['pinyin']) ?></span></h3>
              <p class="muted"><span class="wx-pill"><?= e($c['wuxing']) ?></span> <?= (int) $c['kangxi_strokes'] ?> 画 · <?= e($c['radical']) ?>部</p>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>

<?php elseif ($kind === 'charmap'): ?>
  <?php foreach ($groups as $initial => $list): ?>
    <div class="section">
      <div class="section-head"><h2><?= e($initial) ?></h2></div>
      <p class="chips">
        <?php foreach ($list as $c): ?>
          <a class="tag" href="<?= e(url('zi/' . rawurlencode($c['char']) . '/')) ?>"
             title="<?= e($c['char'] . ' ' . $c['pinyin'] . ' · 五行属' . $c['wuxing'] . ' · ' . $c['kangxi_strokes'] . '画') ?>"><?= e($c['char']) ?></a>
        <?php endforeach; ?>
      </p>
    </div>
  <?php endforeach; ?>

<?php elseif ($kind === 'name'): ?>
  <div class="entry-grid">
    <?php foreach ($rows as $r): ?>
      <a class="entry-card" href="<?= e(url('mingzi/' . (int) $r['id'] . '/')) ?>">
        <h3 style="margin-bottom:2px"><?= e($r['name']) ?></h3>
        <p class="muted"><?= e($r['pinyin']) ?> · <?= e($r['wuxing']) ?></p>
        <p class="muted">综合 <b><?= (int) $r['score'] ?></b> 分 · 命理 <?= (int) $r['metaphysics'] ?> · 文化 <?= (int) $r['culture'] ?></p>
      </a>
    <?php endforeach; ?>
  </div>

<?php elseif ($kind === 'poem'): ?>
  <div class="table-wrap">
    <table class="data">
      <thead><tr><th>用字</th><th>原文出处</th><th>出处篇名</th><th>作者</th></tr></thead>
      <tbody>
        <?php foreach ($poems as $p): ?>
          <tr>
            <td><a href="<?= e(url('zi/' . rawurlencode($p['char']) . '/')) ?>"><b><?= e($p['char']) ?></b></a></td>
            <td><?= e($p['line']) ?></td>
            <td><?= e($p['source']) ?></td>
            <td><?= e((string) $p['author']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>

<?php if (!empty($names)): ?>
  <div class="section-head"><h2><?= e($namesTitle ?? '相关名字') ?></h2></div>
  <?php if (!empty($namesLead)): ?><p class="muted"><?= e($namesLead) ?></p><?php endif; ?>
  <div class="entry-grid">
    <?php foreach ($names as $r): ?>
      <a class="entry-card" href="<?= e(url('mingzi/' . (int) $r['id'] . '/')) ?>">
        <h3 style="margin-bottom:2px"><?= e($r['name']) ?></h3>
        <p class="muted"><?= e($r['pinyin']) ?> · <?= e($r['wuxing']) ?></p>
        <p class="muted">综合 <b><?= (int) $r['score'] ?></b> 分 · 命理 <?= (int) $r['metaphysics'] ?> · 文化 <?= (int) $r['culture'] ?></p>
      </a>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php
$pages = isset($total, $per) ? (int) ceil($total / max(1, $per)) : 1;
if ($pages > 1):
    $link = static fn(int $p) => url(ltrim($base_url, '/')) . ($p > 1 ? '?p=' . $p : '');
    // 分页关系标注：交给 layout 输出 rel=prev / rel=next，声明页与页的先后关系。
    $pageRel = [];
    if ($page > 1)      { $pageRel['prev'] = $link($page - 1); }
    if ($page < $pages) { $pageRel['next'] = $link($page + 1); }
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

<?php include __DIR__ . '/../partials/faq.php'; ?>

<?php if (!empty($related)): ?>
  <div class="card">
    <h2>相关栏目</h2>
    <div class="chips">
      <?php foreach ($related as $r): ?>
        <a class="tag" href="<?= e(url($r['url'])) ?>"><?= e($r['label']) ?></a>
      <?php endforeach; ?>
    </div>
  </div>
<?php endif; ?>
