<h1>字库管理</h1>
<p><a class="btn" href="<?= e(url('admin/char/0/')) ?>">新增汉字</a>
   <?php if ($showAll): ?><a href="<?= e(url('admin/chars/')) ?>">只看上架</a>
   <?php else: ?><a href="<?= e(url('admin/chars/?show=all')) ?>">显示已下架</a><?php endif; ?>
</p>
<form class="card" action="<?= e(url('admin/chars/')) ?>" method="get" style="display:flex;gap:10px">
  <input type="text" name="kw" value="<?= e($kw) ?>" placeholder="按字 / 拼音 / 释义筛选"
         style="flex:1;border:1px solid var(--line);border-radius:10px;padding:10px 12px">
  <button class="btn" type="submit">筛选</button>
</form>
<div class="table-wrap">
  <table class="data">
    <tr><th>字</th><th>拼音</th><th>简体笔画</th><th>康熙笔画</th><th>五行</th><th>部首</th>
        <th>性别</th><th>常用</th><th>字义</th><th>状态</th><th>操作</th></tr>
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
        <td><?= (int) $r['status'] === 1 ? '上架' : '已下架' ?></td>
        <td>
          <a href="<?= e(url('admin/char/' . (int) $r['id'] . '/')) ?>">编辑</a>
          <form method="post" action="<?= e(url('admin/char/status')) ?>" style="display:inline">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
            <?php if ((int) $r['status'] === 1): ?>
              <input type="hidden" name="to" value="0">
              <button type="submit" class="btn-mini" onclick="return confirm('下架该字？下架后不再参与起名筛选，可随时恢复。')">下架</button>
            <?php else: ?>
              <input type="hidden" name="to" value="1">
              <button type="submit" class="btn-mini">上架</button>
            <?php endif; ?>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
  </table>
</div>
<div class="pager">
  <?php for ($i = 1; $i <= $pages; $i++): ?>
    <?php if ($i === $page): ?><span class="cur"><?= $i ?></span>
    <?php else: ?><a href="<?= e(url('admin/chars/?' . http_build_query(array_filter(['p' => $i, 'kw' => $kw, 'show' => $showAll ? 'all' : ''])))) ?>"><?= $i ?></a><?php endif; ?>
  <?php endfor; ?>
</div>
