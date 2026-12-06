<h1>数据库配置</h1>
<p class="muted">填写后会先测试连接，连接成功才写入 <code>.env</code> 并建表导入种子数据。</p>
<form method="post" action="<?= e(url('install/database')) ?>" class="form">
  <?= csrf_field() ?>
  <div class="field">
    <label>数据库类型</label>
    <label class="radio"><input type="radio" name="driver" value="mysql" <?= ($f['driver'] ?? 'mysql') === 'mysql' ? 'checked' : '' ?>> MySQL（生产推荐）</label>
    <label class="radio"><input type="radio" name="driver" value="sqlite" <?= ($f['driver'] ?? '') === 'sqlite' ? 'checked' : '' ?>> SQLite（免装数据库，适合本地验证）</label>
  </div>
  <div class="grid grid-2">
    <div class="field"><label>主机</label><input type="text" name="host" value="<?= e($f['host']) ?>" placeholder="127.0.0.1"></div>
    <div class="field"><label>端口</label><input type="text" name="port" value="<?= e($f['port']) ?>" placeholder="3306"></div>
    <div class="field"><label>数据库名</label><input type="text" name="database" value="<?= e($f['database']) ?>" placeholder="qiming"></div>
    <div class="field"><label>用户名</label><input type="text" name="username" value="<?= e($f['username']) ?>" placeholder="qiming"></div>
  </div>
  <div class="field"><label>密码</label><input type="password" name="db_password" value="" autocomplete="new-password" placeholder="数据库密码"></div>
  <div class="field"><label>SQLite 文件路径（仅选 SQLite 时使用）</label><input type="text" name="sqlite" value="<?= e($f['sqlite']) ?>" placeholder="storage/qiming.sqlite"></div>
  <div class="field">
    <label>站点地址（可选）</label>
    <input type="text" name="base_url" value="<?= e($f['base_url']) ?>" placeholder="https://example.com">
    <p class="hint">留空则按访问域名自动识别。部署在子目录时填到目录，如 https://example.com/qm；sitemap 预生成依赖它。</p>
  </div>
  <div class="form-actions"><button class="btn" type="submit">测试连接并安装</button></div>
</form>
