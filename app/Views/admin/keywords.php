<h1>搜索词分析</h1>
<p class="muted">站内搜索关键词可用于挖掘长尾需求，补充对应栏目或文章。</p>
<p><a class="btn" href="<?= e(url('admin/keywords/export')) ?>">导出 CSV</a></p>
<div class="table-wrap">
  <table class="data">
    <tr><th>关键词</th><th>搜索次数</th><th>最近一次</th></tr>
    <?php foreach ($rows as $r): ?>
      <tr><td><?= e($r['keyword']) ?></td><td><?= (int) $r['n'] ?></td><td class="muted"><?= e((string) $r['last_at']) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="3" class="muted">暂无数据</td></tr><?php endif; ?>
  </table>
</div>
