<h1><?= $row ? '编辑文章' : '新建文章' ?></h1>
<form class="card" action="<?= e(url('admin/article/save')) ?>" method="post">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= (int) ($row['id'] ?? 0) ?>">
  <div class="form-row">
    <label>标题</label>
    <input type="text" name="title" value="<?= e($row['title'] ?? '') ?>" required>
  </div>
  <?php if (!$row): ?>
    <div class="form-row">
      <label>slug（URL 标识，小写字母/数字/连字符）</label>
      <input type="text" name="slug" placeholder="如 wuxing-rumen">
    </div>
  <?php else: ?>
    <p class="form-hint">URL：<?= e(url('zhishi/' . $row['slug'] . '/')) ?></p>
  <?php endif; ?>
  <div class="form-row">
    <label>分类</label>
    <input type="text" name="category" value="<?= e($row['category'] ?? 'zhishi') ?>">
  </div>
  <div class="form-row">
    <label>摘要</label>
    <textarea name="summary" rows="2"><?= e($row['summary'] ?? '') ?></textarea>
  </div>
  <div class="form-row">
    <label>正文</label>
    <textarea name="content" rows="14"><?= e($row['content'] ?? '') ?></textarea>
  </div>
  <div class="form-row">
    <label>状态</label>
    <div class="radio-group">
      <label><input type="radio" name="status" value="1" <?= (!$row || (int) $row['status'] === 1) ? 'checked' : '' ?>>发布</label>
      <label><input type="radio" name="status" value="0" <?= ($row && (int) $row['status'] === 0) ? 'checked' : '' ?>>草稿</label>
    </div>
  </div>
  <button class="btn" type="submit">保存</button>
  <a class="btn btn-ghost" style="color:var(--brand);border-color:var(--line)" href="<?= e(url('admin/articles/')) ?>">返回列表</a>
</form>
