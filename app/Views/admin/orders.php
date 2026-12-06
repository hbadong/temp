<h1>订单管理</h1>
<?php if (get_param('cleaned') !== ''): ?>
  <p class="muted">已清理 <?= (int) get_param('cleaned') ?> 条历史待支付订单。</p>
<?php endif; ?>
<?php
  $qs = array_filter(['status' => $f['status'] ?? '', 'scene' => $f['scene'] ?? '', 'kw' => $f['kw'] ?? ''], fn($v) => $v !== '');
?>
<form class="filter-bar" method="get" action="<?= e(url('admin/orders/')) ?>">
  <select name="status">
    <option value="">全部状态</option>
    <option value="1" <?= ($f['status'] ?? '') === '1' ? 'selected' : '' ?>>已支付</option>
    <option value="0" <?= ($f['status'] ?? '') === '0' ? 'selected' : '' ?>>待支付</option>
  </select>
  <select name="scene">
    <option value="">全部业务</option>
    <?php foreach ($scenes as $sc): ?>
      <option value="<?= e($sc) ?>" <?= ($f['scene'] ?? '') === $sc ? 'selected' : '' ?>><?= e($sc) ?></option>
    <?php endforeach; ?>
  </select>
  <input type="text" name="kw" value="<?= e($f['kw'] ?? '') ?>" placeholder="订单号或姓氏">
  <button type="submit" class="btn">筛选</button>
  <a class="btn" href="<?= e(url('admin/orders/export' . ($qs ? '?' . http_build_query($qs) : ''))) ?>">导出 CSV</a>
  <span class="muted">共 <?= (int) $total ?> 条</span>
</form>
<form class="filter-bar" method="post" action="<?= e(url('admin/orders/cleanup')) ?>">
  <?= csrf_field() ?>
  <span class="muted">清理未支付订单：删除</span>
  <input type="number" name="days" value="7" min="1" max="365" style="width:70px">
  <span class="muted">天前创建且仍未支付的记录（已支付订单一律保留）</span>
  <button type="submit" class="btn-mini" onclick="return confirm('确认清理？该操作不可恢复。')">执行清理</button>
</form>
<div class="table-wrap">
  <table class="data">
    <tr><th>ID</th><th>订单号</th><th>业务</th><th>姓氏</th><th>性别</th><th>出生时间</th>
        <th>金额</th><th>状态</th><th>通道</th><th>支付时间</th><th>创建时间</th><th>操作</th></tr>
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
        <td>
          <form method="post" action="<?= e(url('admin/orders/status')) ?>" style="display:inline">
            <?= csrf_field() ?>
            <input type="hidden" name="order_no" value="<?= e($r['order_no']) ?>">
            <?php if ((int) $r['status'] === 1): ?>
              <input type="hidden" name="to" value="0">
              <button type="submit" class="btn-mini" onclick="return confirm('撤销该订单的已支付状态？用户将重新看到付费墙。')">撤销</button>
            <?php else: ?>
              <input type="hidden" name="to" value="1">
              <button type="submit" class="btn-mini" onclick="return confirm('将该订单标记为已支付？')">补单</button>
            <?php endif; ?>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="12" class="muted">暂无订单</td></tr><?php endif; ?>
  </table>
</div>
<div class="pager">
  <?php for ($i = 1; $i <= $pages; $i++): ?>
    <?php if ($i === $page): ?><span class="cur"><?= $i ?></span>
    <?php else: ?><a href="<?= e(url('admin/orders/?' . http_build_query($qs + ['p' => $i]))) ?>"><?= $i ?></a><?php endif; ?>
  <?php endfor; ?>
</div>
