<div class="breadcrumb">
  <?php $i = 0; foreach ($breadcrumb as $label => $href): $i++; ?>
    <?= $i > 1 ? ' / ' : '' ?><?= $href === '' ? e($label) : '<a href="' . e(url($href)) . '">' . e($label) . '</a>' ?>
  <?php endforeach; ?>
</div>

<div class="card">
  <h1><?= e($h1) ?></h1>
  <p class="muted"><?= e($lead) ?></p>
</div>

<div class="card">
  <h2>输入姓名</h2>
  <form method="get" action="<?= e(url('yingwenming/')) ?>">
    <p>
      <label>姓 <input type="text" name="surname" value="<?= e($surname) ?>" maxlength="2" size="6" placeholder="李"></label>
      &nbsp;
      <label>名 <input type="text" name="given" value="<?= e($given) ?>" maxlength="2" size="6" placeholder="梓涵"></label>
      &nbsp;
      <button type="submit">转换</button>
    </p>
  </form>
  <?php if ($err !== ''): ?><p class="muted" style="color:#c0392b"><?= e($err) ?></p><?php endif; ?>
</div>

<?php if (!empty($rows)): ?>
  <div class="card">
    <table class="table">
      <thead><tr><th style="width:220px">写法</th><th>适用场景</th></tr></thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
          <tr><td><b><?= e($r['name']) ?></b></td><td class="muted"><?= e($r['note']) ?></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>

<?php include __DIR__ . '/../partials/faq.php'; ?>

<?php if (!empty($related)): ?>
  <div class="card">
    <h2>相关栏目</h2>
    <p class="chips">
      <?php foreach ($related as $r): ?>
        <a class="tag" href="<?= e(url($r['url'])) ?>"><?= e($r['label']) ?></a>
      <?php endforeach; ?>
    </p>
  </div>
<?php endif; ?>
