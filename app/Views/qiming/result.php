<?php
/** 渲染单个名字卡片 */
$card = function (array $n, bool $unlocked) {
    $dims  = $n['dims'] ?? [];
    $chars = $n['chars'] ?? [];
    $stk   = array_map(fn($c) => (int) $c['strokes'], $chars);
    ?>
    <div class="name-card">
      <div class="name-hero">
        <span class="name-big"><?= e($n['name']) ?></span>
        <div class="attr-grid">
          <div class="attr"><b>拼音</b><span><?= e($n['pinyin'] ?? '') ?></span></div>
          <div class="attr"><b>五行</b><span><?php foreach ($chars as $c): ?><i class="wx-tag wx-<?= e($c['wuxing']) ?>"><?= e($c['wuxing']) ?></i><?php endforeach; ?></span></div>
          <div class="attr"><b>康熙笔画</b><span><?= $stk ? e(implode('+', $stk)) . '=' . array_sum($stk) : '—' ?></span></div>
        </div>
      </div>

      <div class="name-line">
        <span class="score"><?= (int) $n['score'] ?> 分</span>
        <?php if (isset($n['metaphysics'], $n['culture'])): ?>
          <span class="tag">命理 <?= (int) $n['metaphysics'] ?></span>
          <span class="tag">文化 <?= (int) $n['culture'] ?></span>
        <?php endif; ?>
        <?php foreach (($n['tags'] ?? []) as $t): ?><span class="tag"><?= e($t) ?></span><?php endforeach; ?>
      </div>

      <p class="sum"><?= e($n['summary'] ?? '') ?></p>

      <?php if ($dims): ?>
        <div class="bars">
          <?php foreach ($dims as $k => $d): ?>
            <div class="bar-row" title="<?= e($d['note']) ?>">
              <span class="bar-name"><?= e($k) ?></span>
              <span class="bar-track"><i class="bar-fill" style="width:<?= $d['score'] === null ? 0 : max(0, min(100, (int) $d['score'])) ?>%"></i></span>
              <span class="bar-val"><?= $d['score'] === null ? '—' : (int) $d['score'] ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <?php if (!empty($n['wuge'])): ?>
        <div class="wx-bar" style="margin-top:11px">
          <?php foreach ($n['wuge']['grids'] as $gname => $g): ?>
            <span class="wx-pill"><?= e($gname) ?> <?= (int) $g['number'] ?>（<?= e($g['level']) ?>·<?= e($g['name']) ?>）</span>
          <?php endforeach; ?>
          <span class="wx-pill">三才 <?= e($n['wuge']['sancai']) ?></span>
        </div>
      <?php endif; ?>

      <?php if ($unlocked && $dims): ?>
      <details class="detail">
        <summary>打分明细与用字依据</summary>
        <div class="detail-body">
          <ul class="dim-notes">
            <?php foreach ($dims as $k => $d): if (!$d['note']) continue; ?>
              <li><b><?= e($k) ?></b>：<?= e($d['note']) ?></li>
            <?php endforeach; ?>
          </ul>
        </div>
      </details>
      <?php endif; ?>
    </div>
    <?php
};
?>
<?php include __DIR__ . '/../partials/breadcrumb.php'; ?>

<div class="card">
  <h1 style="margin-bottom:10px"><?= e($sceneMeta['title']) ?>结果</h1>
  <div class="meta-bar">
    <span class="meta-item"><b><?= e($order['surname']) ?></b> 姓</span>
    <span class="meta-item"><b><?= (int) $order['sex'] === 1 ? '男' : '女' ?></b></span>
    <span class="meta-item"><b><?= e($order['birth_time']) ?></b></span>
    <?php if ($order['birth_place'] !== ''): ?><span class="meta-item"><?= e($order['birth_place']) ?></span><?php endif; ?>
    <span class="meta-item meta-no">订单号 <?= e($order['order_no']) ?></span>
  </div>
  <p style="margin-top:10px">
    <button class="btn-mini" type="button" id="copy-link">复制结果链接</button>
    <span class="muted">建议收藏或复制保存；链接丢失后可在
      <a href="<?= e(url('zhaohui/')) ?>">找回结果</a> 页面凭订单号或姓氏 + 出生日期重取。</span>
  </p>

  <?php if ($bazi): ?>
    <h3>四柱排盘</h3>
    <div class="table-wrap">
      <table class="bazi-table">
        <tr><th>柱位</th><th>年柱</th><th>月柱</th><th>日柱</th><th>时柱</th></tr>
        <tr>
          <th>天干</th>
          <?php foreach (['year', 'month', 'day', 'hour'] as $k): ?>
            <td><span class="pillar-gan"><?= e($bazi['pillars'][$k]['gan']) ?></span><br>
              <span class="muted"><?= e(Bazi::GAN_WUXING[$bazi['pillars'][$k]['gan']] ?? '') ?></span></td>
          <?php endforeach; ?>
        </tr>
        <tr>
          <th>地支</th>
          <?php foreach (['year', 'month', 'day', 'hour'] as $k): ?>
            <td><span class="pillar-gan"><?= e($bazi['pillars'][$k]['zhi']) ?></span><br>
              <span class="muted"><?= e(Bazi::ZHI_WUXING[$bazi['pillars'][$k]['zhi']] ?? '') ?></span></td>
          <?php endforeach; ?>
        </tr>
        <tr>
          <th>藏干</th>
          <?php foreach (['year', 'month', 'day', 'hour'] as $k): ?>
            <td class="muted"><?= e(implode('、', Bazi::ZHI_CANGGAN[$bazi['pillars'][$k]['zhi']] ?? [])) ?></td>
          <?php endforeach; ?>
        </tr>
        <tr>
          <th>十神</th>
          <?php foreach (['year', 'month', 'day', 'hour'] as $k): ?>
            <td class="muted">
              <?= e(Wuxing::tenGodDetail($bazi['day_master'], $bazi['pillars'][$k]['gan'])) ?>
              <?php if ($k === 'day'): ?><br>（日主）<?php endif; ?>
            </td>
          <?php endforeach; ?>
        </tr>
      </table>
    </div>
    <p class="form-hint">
      八字：<?= e($bazi['bazi']) ?>　生肖：<?= e($bazi['shengxiao']) ?>　时辰：<?= e($bazi['shichen']) ?>
      <?php if (!empty($bazi['lichun'])): ?>　当年立春：<?= e($bazi['lichun']) ?><?php endif; ?>
      <?php if (!empty($bazi['solar']['note'])): ?>
        <br><span class="muted"><?= e($bazi['solar']['note']) ?></span>
      <?php endif; ?>
    </p>

    <h3 style="margin-top:20px">五行分布</h3>
    <div class="wx-bar">
      <?php foreach (['金', '木', '水', '火', '土'] as $wx): ?>
        <span class="wx-pill wx-<?= e($wx) ?>"><?= e($wx) ?> <?= (int) ($bazi['wuxing'][$wx] ?? 0) ?></span>
      <?php endforeach; ?>
      <?php if (!empty($bazi['missing'])): ?>
        <span class="wx-pill">八字缺：<?= e(implode('、', $bazi['missing'])) ?></span>
      <?php endif; ?>
    </div>
    <?php $st = $bazi['strength']; ?>
    <p style="margin-top:12px">
      日主 <b><?= e($bazi['day_master']) ?></b>（<?= e($bazi['day_master_wx']) ?>），
      强弱判定：<b><?= e($st['level']) ?></b>（同类 <?= (int) $st['same'] ?> / 异类 <?= (int) $st['other'] ?>，月令为<?= e($st['month_wx']) ?>）。
      喜用五行：<b><?= e(implode('、', $st['xiyong'])) ?></b>
      <?php if (!empty($st['jishen'])): ?>，忌神：<?= e(implode('、', $st['jishen'])) ?><?php endif; ?>。
    </p>
    <p class="form-hint"><?= e($st['note']) ?></p>
  <?php endif; ?>
</div>

<?php if ($isTest && !empty($free['report'])): ?>
  <?php $r = $free['report']; ?>
  <div class="card">
    <h2>姓名评分：<span class="score-big"><?= empty($r['scorable']) ? '暂无法评分' : (int) $r['score'] . ' 分' ?></span></h2>
    <?php if (!empty($r['scorable'])): ?>
      <p class="muted">其中命理分（五行 · 五格 · 生肖）<b><?= (int) ($r['metaphysics'] ?? 0) ?></b> 分，文化分（音韵 · 字义 · 搭配 · 独特 · 字形）<b><?= (int) ($r['culture'] ?? 0) ?></b> 分。两类体系的可信度不同，故分开呈现。</p>
    <?php endif; ?>
    <p class="muted"><?= e($r['summary']) ?></p>
    <?php if (!empty($r['missing'])): ?>
      <div class="alert alert-info">以下字未收录于字库，未参与评分：<?= e(implode('、', $r['missing'])) ?></div>
    <?php endif; ?>
    <div class="bars">
      <?php foreach ($r['dims'] as $k => $d): ?>
        <div class="bar-row">
          <span class="bar-name"><?= e($k) ?></span>
          <span class="bar-track"><i class="bar-fill" style="width:<?= $d['score'] === null ? 0 : max(0, min(100, (int) $d['score'])) ?>%"></i></span>
          <span class="bar-val"><?= $d['score'] === null ? '—' : (int) $d['score'] ?></span>
        </div>
      <?php endforeach; ?>
    </div>
    <?php if ($unlocked): ?>
      <ul class="muted" style="font-size:13px;padding-left:18px">
        <?php foreach ($r['dims'] as $k => $d): if (!$d['note']) continue; ?>
          <li><b><?= e($k) ?></b>：<?= e($d['note']) ?></li>
        <?php endforeach; ?>
      </ul>
      <?php if (!empty($r['wuge'])): ?>
        <h3 style="margin-top:16px">五格数理</h3>
        <div class="table-wrap">
          <table class="data">
            <tr><th>格局</th><th>笔画数</th><th>吉凶</th><th>数理名</th><th>释义</th><th>五行</th></tr>
            <?php foreach ($r['wuge']['grids'] as $gname => $g): ?>
              <tr>
                <td><?= e($gname) ?></td><td><?= (int) $g['number'] ?></td>
                <td><span class="badge <?= $g['level'] === '吉' ? 'badge-ok' : 'badge-wait' ?>"><?= e($g['level']) ?></span></td>
                <td><?= e($g['name']) ?></td><td class="muted"><?= e($g['text']) ?></td><td><?= e($g['wuxing']) ?></td>
              </tr>
            <?php endforeach; ?>
            <tr><td>三才</td><td colspan="5"><?= e($r['wuge']['sancai']) ?></td></tr>
          </table>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
<?php else: ?>
  <?php if (!empty($free['samples'])): ?>
    <div class="card">
      <h2>免费方案（<?= count($free['samples']) ?> 组）</h2>
      <p class="muted">以下方案按八维总分排序，可查看完整打分构成。</p>
      <div class="grid grid-2">
        <?php foreach ($free['samples'] as $n): $card($n, true); endforeach; ?>
      </div>
      <?php if (!empty($free['input'])): ?>
        <p style="text-align:center;margin:16px 0 0">
          <button class="btn btn-outline" id="regen" type="button">换一批看看</button>
        </p>
        <p class="muted" style="text-align:center;margin-top:8px">用同样的条件重新筛选一批候选方案。</p>
      <?php endif; ?>
    </div>
  <?php endif; ?>
<?php endif; ?>

<?php if (!$unlocked): ?>
  <div class="paywall">
    <?php $paidKind = $paid['kind'] ?? 'naming'; ?>
    <h3><?= $paidKind === 'test'
        ? '解锁完整评分依据'
        : '解锁全部 ' . (int) ($paid['total'] ?? 0) . ' 组方案' ?></h3>
    <p class="muted"><?= $paidKind === 'test'
        ? '包含这个名字的八维得分明细、五格数理与用字依据，以及针对该名字的调整建议。'
        : '包含每组名字的八维得分明细、五格数理与用字依据，以及备选字组合建议。' ?></p>
    <div class="price">¥<?= e(number_format((float) $order['amount'], 2)) ?> <small>一次性</small></div>

    <?php
    // 锁定态预览必须按场景取内容：姓名测试评的是用户自己填的名字，
    // 铺 4 张写死的「示例名」卡片会让人以为评的不是自己的名字。
    $lockCards = [];
    if (($paid['kind'] ?? 'naming') === 'test' && !empty($free['report']['chars'])) {
        $r0 = $free['report'];
        $lockCards[] = [
            'name'    => $r0['full_name'],
            'pinyin'  => implode(' ', array_column($r0['chars'], 'pinyin')),
            'wuxing'  => array_column($r0['chars'], 'wuxing'),
            'strokes' => implode('+', array_column($r0['chars'], 'strokes'))
                . '=' . array_sum(array_column($r0['chars'], 'strokes')),
            'sum'     => '解锁后显示这个字的八维评分依据与五格数理。',
        ];
    } else {
        $preview = array_slice((array) ($free['samples'] ?? []), 0, 4);
        foreach ($preview as $s) {
            $lockCards[] = [
                'name'    => $s['name'],
                'pinyin'  => $s['pinyin'],
                'wuxing'  => preg_split('//u', (string) $s['wuxing'], -1, PREG_SPLIT_NO_EMPTY) ?: [],
                'strokes' => '',
                'sum'     => '解锁后显示完整寓意与打分依据。',
            ];
        }
    }
    ?>
    <div class="grid grid-2" style="margin:18px 0 4px">
      <?php foreach ($lockCards as $c): ?>
        <div class="name-card locked">
          <div class="name-hero">
            <span class="name-big"><?= e($c['name']) ?></span>
            <div class="attr-grid">
              <div class="attr"><b>拼音</b><span><?= e($c['pinyin']) ?></span></div>
              <div class="attr"><b>五行</b><span><?php foreach ($c['wuxing'] as $w): ?><i class="wx-tag wx-<?= e($w) ?>"><?= e($w) ?></i><?php endforeach; ?></span></div>
              <?php if ($c['strokes'] !== ''): ?><div class="attr"><b>康熙笔画</b><span><?= e($c['strokes']) ?></span></div><?php endif; ?>
            </div>
          </div>
          <p class="sum"><?= e($c['sum']) ?></p>
        </div>
      <?php endforeach; ?>
    </div>

    <div id="pay-box" data-order="<?= e($order['order_no']) ?>"
         data-api="<?= e(url('api/pay/qrcode')) ?>"
         data-status="<?= e(url('api/pay/status/' . $order['order_no'])) ?>">
      <div class="pay-methods">
        <button type="button" data-channel="wechat" class="active">微信支付</button>
        <button type="button" data-channel="alipay">支付宝</button>
      </div>
      <div id="qr-area"></div>
      <p class="pay-status" id="pay-status">支付完成后本页会自动刷新解锁结果。</p>
    </div>
  </div>
<?php else: ?>
  <div class="card">
    <div class="alert alert-info">支付已完成（<?= e((string) $order['paid_at']) ?>，通道 <?= e($order['pay_channel']) ?>），以下为全部方案。</div>
    <?php if (!empty($paid['names'])): ?>
      <h2>全部 <?= count($paid['names']) ?> 组方案</h2>
      <p class="muted">按总分从高到低排列，点击卡片内的用字可查看该字详情。</p>
      <div class="grid grid-2" id="paid-list">
        <?php foreach ($paid['names'] as $i => $n): ?>
          <div class="paid-item"<?= $i >= 24 ? ' style="display:none"' : '' ?>><?php $card($n, true); ?></div>
        <?php endforeach; ?>
      </div>
      <p style="text-align:center;margin:18px 0 0">
        <button class="btn" id="paid-more" type="button" data-step="24"
                data-rest="<?= max(0, count($paid['names']) - 24) ?>">
          显示更多方案（还有 <?= max(0, count($paid['names']) - 24) ?> 组）
        </button>
        <a class="btn btn-outline" href="<?= e(url('jieguo/' . $order['order_no'] . '/export')) ?>">导出方案（TXT）</a>
      </p>
    <?php endif; ?>
  </div>
<?php endif; ?>

<div class="card">
  <p class="muted" style="margin:0">
    说明：排盘与五行喜用为简化模型，起名结果属民俗文化参考，不构成命理结论。
    康熙笔画取自站内字库，未收录之字会在结果中标注而不会以估算值代替。
  </p>
</div>

<script>
(function () {
  var copyBtn = document.getElementById('copy-link');
  if (copyBtn) {
    copyBtn.addEventListener('click', function () {
      var link = window.location.href;
      var done = function () { copyBtn.textContent = '已复制'; setTimeout(function () { copyBtn.textContent = '复制结果链接'; }, 1500); };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(link).then(done, done);
      } else {
        var ta = document.createElement('textarea');
        ta.value = link; document.body.appendChild(ta); ta.select();
        try { document.execCommand('copy'); } catch (e) {}
        document.body.removeChild(ta); done();
      }
    });
  }

  var btn = document.getElementById('regen');
  if (!btn) { return; }
  var input = <?= json_encode($free['input'] ?? null, JSON_UNESCAPED_UNICODE) ?>;
  var csrf = <?= json_encode(csrf_token()) ?>;
  if (!input) { return; }
  btn.addEventListener('click', function () {
    btn.disabled = true;
    btn.textContent = '正在重新生成…';
    var body = new URLSearchParams();
    body.append('_csrf', csrf);
    Object.keys(input).forEach(function (k) { body.append(k, input[k]); });
    fetch(<?= json_encode(url('api/qiming')) ?>, {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
      body: body.toString()
    }).then(function (r) { return r.json(); }).then(function (res) {
      if (res.code === 200 && res.redirect) { window.location.href = res.redirect; return; }
      btn.disabled = false; btn.textContent = '换一批看看';
      alert(res.msg || '生成失败，请稍后重试');
    }).catch(function () {
      btn.disabled = false; btn.textContent = '换一批看看';
      alert('网络异常，请稍后重试');
    });
  });
})();
</script>
