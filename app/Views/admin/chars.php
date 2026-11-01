<h1>字库管理</h1>
<form class="card" action="<?= e(url('admin/chars/')) ?>" method="get" style="display:flex;gap:10px">
  <input type="text" name="kw" value="<?= e($kw) ?>" placeholder="按字 / 拼音 / 释义筛选"
         style="flex:1;border:1px solid var(--line);border-radius:10px;padding:10px 12px">
  <button class="btn" type="submit">筛选</button>
</form>
<div class="table-wrap">
  <table class="data">
    <tr><th>字</th><th>拼音</th><th>简体笔画</th><th>康熙笔画</th><th>五行</th><th>部首</th>
        <th>性别</th><th>常用</th><th>字义</th></tr>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><a href="<?= e(url('zi/' . rawurlencode($r['char']) . '/')) ?>" target="_blank"><?= e($r['char']) ?></a></td>
        <td><?= e($r['pinyin']) ?></td>
        <td><?= (int) $r['strokes'] ?></td>
        <td><?= (int) $r['kangxi_strokes'] ?></td>
        <td><?= e($r['wuxing']) ?></td>
        <td><?= e($r['radical']) ?></td>
        <td><?= e($r['gender']) ?></td>
        <td><?= (int) $r['is_common'] === 1 ? '是' : '否' ?></td>
        <td class="muted"><?= e($r['meaning']) ?></td>
      </tr>
    <?php endforeach; ?>
  </table>
</div>
<div class="pager">
  <?php for ($i = 1; $i <= $pages; $i++): ?>
    <?php if ($i === $page): ?><span class="cur"><?= $i ?></span>
    <?php else: ?><a href="<?= e(url('admin/chars/?p=' . $i . ($kw !== '' ? '&kw=' . urlencode($kw) : ''))) ?>"><?= $i ?></a><?php endif; ?>
  <?php endfor; ?>
</div>
