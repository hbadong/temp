<?php include __DIR__ . '/../partials/breadcrumb.php'; ?>
<div class="grid grid-2" style="align-items:start">
  <div class="card">
    <h1 style="font-size:34px;margin-bottom:6px"><?= e($row['char']) ?></h1>
    <p class="muted">拼音 <?= e($row['pinyin']) ?></p>
    <table class="data" style="margin-top:12px">
      <tr><th>康熙笔画</th><td><?= (int) $row['kangxi_strokes'] ?> 画（简体 <?= (int) $row['strokes'] ?> 画）</td></tr>
      <tr><th>五行属性</th><td><span class="wx-pill wx-<?= e($row['wuxing']) ?>"><?= e($row['wuxing']) ?></span></td></tr>
      <tr><th>部首</th><td><?= e($row['radical']) ?></td></tr>
      <tr><th>性别倾向</th><td><?= ['m' => '偏男名', 'f' => '偏女名', 'u' => '中性'][$row['gender']] ?? '中性' ?></td></tr>
    </table>
    <p class="form-hint">五行按字形部首判定法赋值（<?= e($row['radical']) ?>部），全站统一口径。</p>
    <h3 style="margin-top:16px">字义</h3>
    <p><?= e($row['meaning']) ?></p>
    <?php if ($poem): ?>
      <h3>出处</h3>
      <blockquote style="margin:0;padding-left:14px;border-left:3px solid var(--line);color:var(--ink-2)">
        <?= e($poem['line']) ?><br><span class="muted">—— <?= e($poem['source']) ?></span>
      </blockquote>
    <?php endif; ?>
  </div>
  <div>
    <div class="card">
      <h3>可搭配的名字</h3>
      <p class="muted">与「<?= e($row['char']) ?>」五行相同（<?= e($row['wuxing']) ?>）的常用字组合：</p>
      <div class="chips">
        <?php foreach ($combos as $c): ?>
          <span class="char-chip"><b><?= e($c) ?></b></span>
        <?php endforeach; ?>
      </div>
      <p style="margin-top:14px"><a class="btn btn-block" href="<?= e(url('qiming/baobao/')) ?>">用这个字起名</a></p>
    </div>
    <div class="card">
      <h3>同五行用字</h3>
      <div class="chips">
        <?php foreach ($partners as $p): ?>
          <a class="char-chip" href="<?= e(url('zi/' . rawurlencode($p['char']) . '/')) ?>">
            <b><?= e($p['char']) ?></b><span><?= e($p['pinyin']) ?></span>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
    <?php if (!empty($sameRadical)): ?>
    <div class="card">
      <h3>同部首用字（<?= e($row['radical']) ?>部）</h3>
      <p class="muted">部首相同的字字形同源，也常落在同一组生肖字根里，可整组替换。</p>
      <div class="chips">
        <?php foreach ($sameRadical as $p): ?>
          <a class="char-chip" href="<?= e(url('zi/' . rawurlencode($p['char']) . '/')) ?>">
            <b><?= e($p['char']) ?></b><span><?= e($p['pinyin']) ?></span>
          </a>
        <?php endforeach; ?>
      </div>
      <p style="margin-top:10px"><a class="tag" href="<?= e(url('zidian/bushou/' . rawurlencode((string) $row['radical_key']) . '/')) ?>">查看<?= e($row['radical']) ?>部全部用字 →</a></p>
    </div>
    <?php endif; ?>
    <?php if (!empty($sameStrokes)): ?>
    <div class="card">
      <h3>同康熙笔画用字（<?= (int) $row['kangxi_strokes'] ?> 画）</h3>
      <p class="muted">五格数理由笔画推得，同笔画字互换不改变数理，是调音韵时的首选替换项。</p>
      <div class="chips">
        <?php foreach ($sameStrokes as $p): ?>
          <a class="char-chip" href="<?= e(url('zi/' . rawurlencode($p['char']) . '/')) ?>">
            <b><?= e($p['char']) ?></b><span><?= e($p['pinyin']) ?></span>
          </a>
        <?php endforeach; ?>
      </div>
      <p style="margin-top:10px"><a class="tag" href="<?= e(url('zidian/bihua/' . (int) $row['kangxi_strokes'] . '/')) ?>">查看<?= (int) $row['kangxi_strokes'] ?>画全部用字 →</a></p>
    </div>
    <?php endif; ?>
    <?php if (!empty($facetLinks)): ?>
    <div class="card">
      <h3>字库分面</h3>
      <div class="chips">
        <?php foreach ($facetLinks as $f): ?>
          <a class="tag" href="<?= e(url($f['url'])) ?>"><?= e($f['label']) ?></a>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>
