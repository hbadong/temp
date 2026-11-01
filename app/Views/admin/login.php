<div class="login-box">
  <div class="card">
    <h2>管理后台登录</h2>
    <?php if (!empty($error)): ?>
      <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>
    <form action="<?= e(url('admin/login')) ?>" method="post">
      <?= csrf_field() ?>
      <div class="form-row">
        <label>用户名</label>
        <input type="text" name="username" value="<?= e($user ?? '') ?>" required autocomplete="username">
      </div>
      <div class="form-row">
        <label>密码</label>
        <input type="password" name="password" required autocomplete="current-password"
               style="width:100%;border:1px solid var(--line);border-radius:10px;padding:11px 12px">
      </div>
      <button class="btn btn-block" type="submit">登录</button>
    </form>
    <p class="form-hint">首次安装的默认账号见安装脚本输出，登录后请立即修改密码。</p>
  </div>
</div>
