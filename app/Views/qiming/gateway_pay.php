<div class="login-box" style="max-width:560px">
  <div class="card">
    <h2>收银台</h2>
    <div class="alert alert-error">真实支付网关尚未接入，当前无法完成收款。</div>
    <p class="muted">本站支付通道为 <code>gateway</code>，但尚未配置微信/支付宝下单接口。
      请在 <code>ResultController::gateway()</code> 中接入网关下单与跳转逻辑，
      或把 <code>QM_PAY_MODE</code> 改回 <code>mock</code> 用于本地演示。</p>
    <table class="data" style="margin:14px 0">
      <tr><th>订单号</th><td><?= e($order['order_no']) ?></td></tr>
      <tr><th>业务</th><td><?= e($order['scene']) ?></td></tr>
      <tr><th>金额</th><td>¥<?= e(number_format((float) $order['amount'], 2)) ?></td></tr>
      <tr><th>通道</th><td><?= e($channel === 'alipay' ? '支付宝' : '微信支付') ?></td></tr>
    </table>
    <p><a class="btn" href="<?= e(url('jieguo/' . $order['order_no'] . '/')) ?>">返回结果页</a></p>
  </div>
</div>
