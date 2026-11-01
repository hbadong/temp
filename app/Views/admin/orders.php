<h1>订单管理</h1>
<div class="table-wrap">
  <table class="data">
    <tr><th>ID</th><th>订单号</th><th>业务</th><th>姓氏</th><th>性别</th><th>出生时间</th>
        <th>金额</th><th>状态</th><th>通道</th><th>支付时间</th><th>创建时间</th></tr>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><?= (int) $r['id'] ?></td>
        <td><a href="<?= e(url('jieguo/' . $r['order_no'] . '/')) ?>" target="_blank"><?= e($r['order_no']) ?></a></td>
        <td><?= e($r['scene']) ?></td>
        <td><?= e($r['surname']) ?></td>
        <td><?= (int) $r['sex'] === 1 ? '男' : '女' ?></td>
        <td class="muted"><?= e($r['birth_time']) ?></td>
        <td>¥<?= e($r['amount']) ?></td>
        <td><?= (int) $r['status'] === 1
            ? '<span class="badge badge-ok">已支付</span>'
            : '<span class="badge badge-wait">待支付</span>' ?></td>
        <td><?= e($r['pay_channel']) ?></td>
        <td class="muted"><?= e((string) $r['paid_at']) ?></td>
        <td class="muted"><?= e($r['created_at']) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="11" class="muted">暂无订单</td></tr><?php endif; ?>
  </table>
</div>
<div class="pager">
  <?php for ($i = 1; $i <= $pages; $i++): ?>
    <?php if ($i === $page): ?><span class="cur"><?= $i ?></span>
    <?php else: ?><a href="<?= e(url('admin/orders/?p=' . $i)) ?>"><?= $i ?></a><?php endif; ?>
  <?php endfor; ?>
</div>
