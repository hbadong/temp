<div class="login-box" style="max-width:600px">
  <div class="card">
    <h1>找回我的起名结果</h1>
    <p class="muted">结果页链接本身就是访问凭据，建议直接收藏或复制保存。如果链接丢失，可以用下面两种方式找回。</p>

    <?php if ($error !== ''): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

    <form method="post" action="<?= e(url('zhaohui/find')) ?>" style="margin-top:14px">
      <?= csrf_field() ?>
      <label class="block">方式一：按订单号找回
        <input type="text" name="order_no" value="<?= e($q['order_no']) ?>" placeholder="如 2611265BAC4EB39E97">
      </label>
      <label class="block">方式二：按姓氏 + 出生日期检索
        <span style="display:flex;gap:8px">
          <input type="text" name="surname" maxlength="2" value="<?= e($q['surname']) ?>" placeholder="姓氏" style="flex:0 0 110px">
          <input type="date" name="birth_date" value="<?= e($q['birth_date']) ?>" style="flex:1">
        </span>
      </label>
      <button class="btn btn-block" type="submit">找回</button>
      <p class="muted" style="margin-top:10px">两种方式填其一即可；按姓氏 + 生日检索只返回与下单信息完全一致的记录。</p>
    </form>

    <?php if ($rows): ?>
      <table class="data" style="margin-top:16px">
        <tr><th>订单号</th><th>业务</th><th>状态</th><th>下单时间</th><th></th></tr>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td><?= e($r['order_no']) ?></td>
            <td><?= e($r['scene']) ?></td>
            <td><?= (int) $r['status'] === 1 ? '已支付' : '待支付' ?></td>
            <td class="muted"><?= e($r['created_at']) ?></td>
            <td><a href="<?= e(url('jieguo/' . $r['order_no'] . '/')) ?>">查看结果</a></td>
          </tr>
        <?php endforeach; ?>
      </table>
    <?php endif; ?>
  </div>
</div>
