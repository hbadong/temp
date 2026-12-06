<div class="breadcrumb">
  <?php $i = 0; foreach ($breadcrumb as $label => $href): $i++; ?>
    <?= $i > 1 ? ' / ' : '' ?><?= $href === '' ? e($label) : '<a href="' . e(url($href)) . '">' . e($label) . '</a>' ?>
  <?php endforeach; ?>
</div>

<div class="card">
  <h1><?= e($h1) ?></h1>
  <p class="muted"><?= e($lead) ?></p>
</div>

<div class="card">
  <h2>查询条件</h2>
  <form method="get" action="<?= e(url($line . '/search/')) ?>" class="query-form">
    <p>
      <label>关键字
        <input type="text" name="kw" value="<?= e($kw) ?>" maxlength="20" placeholder="汉字或拼音，如 信 / xin">
      </label>
      <?php if (!empty($facets)): ?>
        <label><?= e($conf['分面']) ?>
          <select name="facet">
            <option value="">不限</option>
            <?php foreach ($facets as $f): ?>
              <option value="<?= e($f) ?>"<?= $f === $facet ? ' selected' : '' ?>><?= e($f) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
      <?php endif; ?>
      <?php if (!empty($conf['lens'])): ?>
        <label>字数
          <select name="len">
            <option value="">不限</option>
            <?php foreach ($conf['lens'] as $n): ?>
              <option value="<?= (int) $n ?>"<?= (int) $n === (int) $len ? ' selected' : '' ?>><?= (int) $n ?> 字</option>
            <?php endforeach; ?>
          </select>
        </label>
      <?php endif; ?>
      <button type="submit">查询</button>
    </p>
  </form>
  <p class="muted">候选池共 <b><?= (int) $total ?></b> 条，匹配结果最多展示 200 条。</p>
</div>

<?php if ($searched): ?>
  <div class="card">
    <h2>查询结果（<?= count($rows) ?> 条）</h2>
    <?php if (empty($rows)): ?>
      <p class="muted">没有匹配的候选。可以换一个关键字，或把条件放宽——比如把字数改成「不限」。</p>
      <p class="muted">也可以回到 <a href="<?= e(url($line . '/')) ?>"><?= e($lineName) ?></a> 按分类浏览。</p>
    <?php else: ?>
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
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php include __DIR__ . '/../partials/faq.php'; ?>
