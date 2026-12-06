<h1>系统已安装</h1>
<div class="alert alert-warn">
  检测到安装锁文件 <code><?= e($lock) ?></code>，安装向导已关闭，以免误操作覆盖现有数据。
</div>
<p class="muted">如果确实需要重新安装：先备份数据库，再删除该锁文件后刷新本页。重装会保留已存在的表结构，并按 <code>data/</code> 下的种子数据补齐内容。</p>
<div class="form-actions">
  <a class="btn" href="<?= e(url('admin/login')) ?>">前往后台登录</a>
  <a class="btn btn-ghost" href="<?= e(url('/')) ?>">访问首页</a>
</div>
