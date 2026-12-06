<h1>设置管理员账号</h1>
<p class="muted">用于登录后台，请设置一个不与其他站点重复的密码。</p>
<?php if (!empty($inst['result'])): ?>
<div class="card">
  <div class="card-head"><h3>数据导入结果</h3></div>
  <div class="card-body">
    <ul class="plain-list">
      <li>字库：<b><?= (int) ($inst['result']['chars'] ?? 0) ?></b> 字</li>
      <li>姓氏笔画：<b><?= (int) ($inst['result']['surnames'] ?? 0) ?></b> 条</li>
      <li>诗词出处：<b><?= (int) ($inst['result']['poems'] ?? 0) ?></b> 条</li>
      <li>知识文章：新增 <b><?= (int) ($inst['result']['articles']['added'] ?? 0) ?></b> 篇</li>
      <li>数据表索引：新建 <b><?= (int) ($inst['result']['idx_added'] ?? 0) ?></b> 个</li>
    </ul>
    <?php if (!empty($inst['result']['idx_failed']) || !empty($inst['result']['mig_failed'])): ?>
      <p class="muted">部分结构操作未成功（多为权限受限），站点仍可运行，详见 <code>log/</code> 或安装日志。</p>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>
<form method="post" action="<?= e(url('install/admin')) ?>" class="form">
  <?= csrf_field() ?>
  <div class="field"><label>用户名</label><input type="text" name="username" value="<?= e($f['username'] ?? 'admin') ?>" autocomplete="username"></div>
  <div class="field"><label>密码（至少 8 位）</label><input type="password" name="password" value="" autocomplete="new-password"></div>
  <div class="field"><label>确认密码</label><input type="password" name="password2" value="" autocomplete="new-password"></div>
  <div class="form-actions"><button class="btn" type="submit">完成安装</button></div>
</form>
