<h1>仪表盘</h1>
<div class="stat-grid">
  <div class="stat"><b>累计订单</b><span><?= (int) $stat['orders_total'] ?></span></div>
  <div class="stat"><b>已支付订单</b><span><?= (int) $stat['orders_paid'] ?></span></div>
  <div class="stat"><b>累计收入</b><span>¥<?= e(number_format((float) $stat['revenue'], 2)) ?></span></div>
  <div class="stat"><b>今日订单 / 支付</b><span><?= (int) $stat['orders_today'] ?> / <?= (int) $stat['paid_today'] ?></span></div>
  <div class="stat"><b>字库用字</b><span><?= (int) $stat['chars'] ?></span></div>
  <div class="stat"><b>文章数</b><span><?= (int) $stat['articles'] ?></span></div>
  <div class="stat"><b>搜索次数</b><span><?= (int) $stat['searches'] ?></span></div>
  <div class="stat"><b>支付通道</b><span style="font-size:16px"><?= e(app('pay_mode')) ?></span></div>
</div>

<div class="grid grid-2">
  <div class="card">
    <h3>最近订单</h3>
    <div class="table-wrap">
      <table class="data">
        <tr><th>订单号</th><th>业务</th><th>姓氏</th><th>金额</th><th>状态</th><th>时间</th></tr>
        <?php foreach ($recent as $r): ?>
          <tr>
            <td><a href="<?= e(url('jieguo/' . $r['order_no'] . '/')) ?>" target="_blank"><?= e($r['order_no']) ?></a></td>
            <td><?= e($r['scene']) ?></td>
            <td><?= e($r['surname']) ?></td>
            <td>¥<?= e($r['amount']) ?></td>
            <td><?= (int) $r['status'] === 1
                ? '<span class="badge badge-ok">已支付</span>'
                : '<span class="badge badge-wait">待支付</span>' ?></td>
            <td class="muted"><?= e($r['created_at']) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$recent): ?><tr><td colspan="6" class="muted">暂无订单</td></tr><?php endif; ?>
      </table>
    </div>
  </div>
  <div class="card">
    <h3>热门搜索词</h3>
    <div class="table-wrap">
      <table class="data">
        <tr><th>关键词</th><th>次数</th></tr>
        <?php foreach ($topKw as $k): ?>
          <tr><td><?= e($k['keyword']) ?></td><td><?= (int) $k['n'] ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$topKw): ?><tr><td colspan="2" class="muted">暂无数据</td></tr><?php endif; ?>
      </table>
    </div>
  </div>
</div>
