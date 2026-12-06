<h1>环境检查</h1>
<p class="muted">安装前先确认运行环境满足要求。标「可选」的项不满足也可以继续。</p>
<div class="table-wrap">
  <table class="data">
    <tr><th style="width:44%">检查项</th><th style="width:56%">结果</th></tr>
    <?php foreach ($checks as $c): ?>
      <tr>
        <td><?= e($c['name']) ?><?= !empty($c['optional']) ? ' <span class="muted">（可选）</span>' : '' ?></td>
        <td>
          <?php if ($c['ok']): ?>
            <span class="badge badge-ok">通过</span>
          <?php elseif (!empty($c['optional'])): ?>
            <span class="badge badge-wait">未满足</span>
          <?php else: ?>
            <span class="badge badge-bad">不通过</span>
          <?php endif; ?>
          <span class="muted"> <?= e($c['note']) ?></span>
        </td>
      </tr>
    <?php endforeach; ?>
  </table>
</div>
<div class="form-actions">
  <?php if ($pass): ?>
    <a class="btn" href="<?= e(url('install/database')) ?>">下一步：配置数据库</a>
  <?php else: ?>
    <span class="muted">请先解决上方标记为「不通过」的项目，然后刷新本页重试。</span>
    <a class="btn btn-ghost" href="<?= e(url('install/')) ?>">重新检查</a>
  <?php endif; ?>
</div>
