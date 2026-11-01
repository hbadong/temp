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
<div class="breadcrumb"><a href="<?= e(url('/')) ?>">首页</a> / <a href="<?= e(url('qiming/baobao/')) ?>">起名</a> / 结果</div>

<div class="card">
  <h1 style="margin-bottom:10px"><?= e($sceneMeta['title']) ?>结果</h1>
  <div class="meta-bar">
    <span class="meta-item"><b><?= e($order['surname']) ?></b> 姓</span>
    <span class="meta-item"><b><?= (int) $order['sex'] === 1 ? '男' : '女' ?></b></span>
    <span class="meta-item"><b><?= e($order['birth_time']) ?></b></span>
    <?php if ($order['birth_place'] !== ''): ?><span class="meta-item"><?= e($order['birth_place']) ?></span><?php endif; ?>
    <span class="meta-item meta-no">订单号 <?= e($order['order_no']) ?></span>
  </div>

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
      <p class="muted">以下方案按六维总分排序，可查看完整打分构成。</p>
      <div class="grid grid-2">
        <?php foreach ($free['samples'] as $n): $card($n, true); endforeach; ?>
      </div>
    </div>
  <?php endif; ?>
<?php endif; ?>

<?php if (!$unlocked): ?>
  <div class="paywall">
    <h3>解锁全部 <?= (int) ($paid['total'] ?? 0) ?> 组方案</h3>
    <p class="muted">包含每组名字的六维得分明细、五格数理与用字依据，以及备选字组合建议。</p>
    <div class="price">¥<?= e(number_format((float) $order['amount'], 2)) ?> <small>一次性</small></div>

    <div class="grid grid-2" style="margin:18px 0 4px">
      <?php for ($i = 0; $i < 4; $i++): ?>
        <div class="name-card locked">
          <div class="name-hero">
            <span class="name-big">示例名</span>
            <div class="attr-grid">
              <div class="attr"><b>拼音</b><span>shì lì</span></div>
              <div class="attr"><b>五行</b><span><i class="wx-tag wx-木">木</i><i class="wx-tag wx-水">水</i></span></div>
              <div class="attr"><b>康熙笔画</b><span>8+5=13</span></div>
            </div>
          </div>
          <p class="sum">解锁后显示完整寓意与打分依据。</p>
        </div>
      <?php endfor; ?>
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
