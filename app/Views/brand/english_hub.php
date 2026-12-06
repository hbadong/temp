<div class="breadcrumb">
  <?php $i = 0; foreach ($breadcrumb as $label => $href): $i++; ?>
    <?= $i > 1 ? ' / ' : '' ?><?= $href === '' ? e($label) : '<a href="' . e(url($href)) . '">' . e($label) . '</a>' ?>
  <?php endforeach; ?>
</div>

<div class="card">
  <h1><?= e($h1) ?></h1>
  <p class="muted"><?= e($lead) ?></p>
  <p class="muted"><b>数据边界：</b><?= e(str_replace('**', '', $boundary)) ?></p>
</div>

<div class="card">
  <h2>按性别</h2>
  <p class="chips">
    <?php foreach ($sexes as $s): ?>
      <a class="tag" href="<?= e(url(ltrim($s['url'], '/'))) ?>"><?= e($s['label']) ?> <span class="muted"><?= e($s['meta']) ?></span></a>
    <?php endforeach; ?>
  </p>
</div>

<div class="card">
  <h2>按首字母</h2>
  <p class="chips">
    <?php foreach ($initials as $f): ?>
      <a class="tag" href="<?= e(url(ltrim($f['url'], '/'))) ?>"><?= e($f['label']) ?> <span class="muted"><?= e($f['meta']) ?></span></a>
    <?php endforeach; ?>
  </p>
</div>

<div class="card">
  <h2>选英文名的三条思路</h2>
  <ol class="muted">
    <li><b>首字母与中文名拼音呼应。</b>姓李可选 L 开头的名字，名片与邮箱署名读起来更连贯。</li>
    <li><b>音节数与中文名接近。</b>两字中文名配两音节英文名，自我介绍时节奏更顺。</li>
    <li><b>避开歧义与过度通用的名字。</b>含义不明、易被误读或同龄人扎堆的名字，辨识度反而低。</li>
  </ol>
  <p class="muted">另需区分：护照、机票、签证必须用汉语拼音且与证件完全一致，那是
    <a href="<?= e(url('yingwenming/pinyin/')) ?>">拼音署名</a>，与自选的英文名不是一回事。</p>
</div>

<?php include __DIR__ . '/../partials/faq.php'; ?>

<?php if (!empty($related)): ?>
  <div class="card">
    <h2>相关栏目</h2>
    <p class="chips">
      <?php foreach ($related as $r): ?>
        <a class="tag" href="<?= e(url(ltrim($r['url'], '/'))) ?>"><?= e($r['label']) ?></a>
      <?php endforeach; ?>
    </p>
  </div>
<?php endif; ?>
