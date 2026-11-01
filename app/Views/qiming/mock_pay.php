<div class="login-box" style="max-width:520px">
  <div class="card">
    <h2>模拟支付</h2>
    <?php if (!$valid): ?>
      <div class="alert alert-error">支付签名校验失败，请回到结果页重新发起支付。</div>
      <a class="btn" href="<?= e(url('jieguo/' . $order['order_no'] . '/')) ?>">返回结果页</a>
    <?php else: ?>
      <p class="muted">这是本地演示用的模拟收银台，用于替代真实支付网关。生产环境请删除
        <code>/pay/mock</code> 路由并接入微信或支付宝。</p>
      <table class="data" style="margin:14px 0">
        <tr><th>订单号</th><td><?= e($order['order_no']) ?></td></tr>
        <tr><th>业务</th><td><?= e($order['scene']) ?></td></tr>
        <tr><th>金额</th><td>¥<?= e(number_format((float) $order['amount'], 2)) ?></td></tr>
        <tr><th>通道</th><td><?= e($channel === 'alipay' ? '支付宝' : '微信支付') ?></td></tr>
      </table>
      <button type="button" class="btn btn-block btn-gold" id="mock-confirm">确认支付（模拟）</button>
      <p class="pay-status" id="pay-status"></p>
      <p style="margin-top:12px"><a href="<?= e(url('jieguo/' . $order['order_no'] . '/')) ?>">暂不支付，返回结果页</a></p>
    <?php endif; ?>
  </div>
</div>
<script>
(function () {
  var btn = document.getElementById('mock-confirm');
  if (!btn) { return; }
  btn.addEventListener('click', function () {
    btn.disabled = true;
    var body = new URLSearchParams();
    body.append('order_no', <?= json_encode($order['order_no'], JSON_UNESCAPED_UNICODE) ?>);
    body.append('sign', <?= json_encode($sign, JSON_UNESCAPED_UNICODE) ?>);
    body.append('channel', <?= json_encode($channel, JSON_UNESCAPED_UNICODE) ?>);
    fetch(<?= json_encode(url('api/pay/mock-confirm')) ?>, {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
      body: body.toString()
    }).then(function (r) { return r.json(); }).then(function (res) {
      if (res.code === 200 && res.url) { window.location.href = res.url; return; }
      document.getElementById('pay-status').textContent = res.msg || '支付失败';
      btn.disabled = false;
    });
  });
})();
</script>
