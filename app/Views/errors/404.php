<div class="card" style="text-align:center;padding:60px 22px">
  <h1 style="font-size:52px;color:var(--brand);margin-bottom:6px">404</h1>
  <p class="muted"><?= e($title ?? '页面不存在') ?>，可能链接已失效或地址输入有误。</p>
  <p style="margin-top:20px">
    <a class="btn" href="<?= e(url('/')) ?>">回到首页</a>
    <a class="btn btn-ghost" style="color:var(--brand);border-color:var(--line)" href="<?= e(url('qiming/baobao/')) ?>">去起名</a>
  </p>
</div>
