<h1>安装完成</h1>
<p class="muted">站点已经可以访问。建议现在就删除安装入口或改掉它的访问路径。</p>
<div class="card">
  <div class="card-head"><h3>摘要</h3></div>
  <div class="card-body">
    <ul class="plain-list">
      <?php if (!empty($done['user'])): ?><li>后台账号：<b><?= e($done['user']) ?></b></li><?php endif; ?>
      <?php if (!empty($done['at'])): ?><li>完成时间：<?= e($done['at']) ?></li><?php endif; ?>
      <?php if (!empty($done['result']['chars'])): ?><li>已导入字库 <b><?= (int) $done['result']['chars'] ?></b> 字</li><?php endif; ?>
      <?php if (!empty($done['result']['articles']['added'])): ?><li>已导入文章 <b><?= (int) $done['result']['articles']['added'] ?></b> 篇</li><?php endif; ?>
    </ul>
    <p class="muted">安装锁已写入 <code>storage/install.lock</code>，再次访问安装向导会被拒绝。需要重装时删除该文件。</p>
  </div>
</div>
<div class="form-actions">
  <a class="btn" href="<?= e(url('admin/login')) ?>">前往后台登录</a>
  <a class="btn btn-ghost" href="<?= e(url('/')) ?>">访问首页</a>
</div>
