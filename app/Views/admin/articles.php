<h1>文章管理</h1>
<p><a class="btn" href="<?= e(url('admin/article/0/')) ?>">新建文章</a></p>
<?php $qs = array_filter(['kw' => $f['kw'] ?? '', 'category' => $f['category'] ?? '', 'status' => $f['status'] ?? ''], fn($v) => $v !== ''); ?>
<div class="card">
  <div class="card-body">
    <form class="filter-bar" action="<?= e(url('admin/articles/')) ?>" method="get">
      <input type="text" name="kw" value="<?= e($f['kw'] ?? '') ?>" placeholder="标题或 slug">
      <select name="category">
        <option value="">全部分类</option>
        <?php foreach ($cats as $c): ?>
          <option value="<?= e($c) ?>" <?= ($f['category'] ?? '') === $c ? 'selected' : '' ?>><?= e($c) ?></option>
        <?php endforeach; ?>
      </select>
      <select name="status">
        <option value="">全部状态</option>
        <option value="1" <?= ($f['status'] ?? '') === '1' ? 'selected' : '' ?>>已发布</option>
        <option value="0" <?= ($f['status'] ?? '') === '0' ? 'selected' : '' ?>>草稿</option>
      </select>
      <button class="btn" type="submit">筛选</button>
      <?php if ($qs): ?><a class="btn" href="<?= e(url('admin/articles/')) ?>">重置</a><?php endif; ?>
      <span class="muted">共 <?= (int) $total ?> 篇</span>
    </form>
  </div>
</div>
<div class="table-wrap">
  <table class="data">
    <tr><th>ID</th><th>标题</th><th>slug</th><th>分类</th><th>状态</th><th>阅读</th><th>创建时间</th><th>操作</th></tr>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><?= (int) $r['id'] ?></td>
        <td><?= e($r['title']) ?></td>
        <td class="muted"><?= e($r['slug']) ?></td>
        <td><?= e($r['category']) ?></td>
        <td><?= (int) $r['status'] === 1 ? '已发布' : '草稿' ?></td>
        <td><?= (int) $r['views'] ?></td>
        <td class="muted"><?= e($r['created_at']) ?></td>
        <td>
          <a href="<?= e(url('admin/article/' . (int) $r['id'] . '/')) ?>">编辑</a> ·
          <a href="<?= e(url('zhishi/' . rawurlencode($r['slug']) . '/')) ?>" target="_blank">预览</a> ·
          <form method="post" action="<?= e(url('admin/article/delete')) ?>" style="display:inline">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
            <button type="submit" class="btn-mini" onclick="return confirm('删除该文章？该操作不可恢复。')">删除</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="8" class="muted">没有匹配的文章</td></tr><?php endif; ?>
  </table>
</div>
<?= pager_html($page, $pages, 'admin/articles/', $qs) ?>
