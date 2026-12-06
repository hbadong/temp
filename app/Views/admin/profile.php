<h1>账号设置</h1>
<p class="muted">用于登录后台的账号信息。修改用户名或密码都需要先输入当前密码确认身份。</p>

<?php if ($ok === '1'): ?><div class="alert alert-ok">已保存。下次登录请使用新的账号信息。</div><?php endif; ?>
<?php
$errs = [
    'current'  => '当前密码不正确。',
    'user'     => '用户名需为 3–32 位的字母、数字或下划线。',
    'dup'      => '该用户名已被占用，请换一个。',
    'short'    => '新密码至少 8 位。',
    'mismatch' => '两次输入的新密码不一致。',
];
if ($err !== '' && isset($errs[$err])): ?>
  <div class="alert alert-error"><?= e($errs[$err]) ?></div>
<?php endif; ?>

<div class="grid grid-2">
  <div class="card">
    <div class="card-head"><h3>登录信息</h3></div>
    <div class="card-body">
      <form method="post" action="<?= e(url('admin/profile/save')) ?>" class="form">
        <?= csrf_field() ?>
        <div class="field">
          <label>用户名</label>
          <input type="text" name="username" value="<?= e((string) $row['username']) ?>" autocomplete="username" required>
          <p class="hint">3–32 位，仅限字母、数字与下划线。</p>
        </div>
        <div class="field">
          <label>当前密码</label>
          <input type="password" name="current_password" value="" autocomplete="current-password" required>
        </div>
        <hr class="sep">
        <div class="field">
          <label>新密码</label>
          <input type="password" name="new_password" value="" autocomplete="new-password">
          <p class="hint">留空表示不修改密码；如需修改，至少 8 位。</p>
        </div>
        <div class="field">
          <label>确认新密码</label>
          <input type="password" name="new_password2" value="" autocomplete="new-password">
        </div>
        <div class="form-actions"><button class="btn" type="submit">保存修改</button></div>
      </form>
    </div>
  </div>
  <div class="card">
    <div class="card-head"><h3>账号信息</h3></div>
    <div class="card-body">
      <table class="data">
        <tr><th>账号 ID</th><td><?= (int) $row['id'] ?></td></tr>
        <tr><th>用户名</th><td><?= e((string) $row['username']) ?></td></tr>
        <tr><th>最近登录</th><td><?= e((string) ($row['last_login_at'] ?? '') ?: '（本次为首次登录）') ?></td></tr>
        <tr><th>创建时间</th><td><?= e((string) ($row['created_at'] ?? '')) ?></td></tr>
      </table>
      <p class="muted">密码以 <code>password_hash()</code> 单向散列存储，系统不保存也无法还原明文。</p>
    </div>
  </div>
</div>
