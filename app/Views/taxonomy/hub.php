<div class="breadcrumb">
  <?php $i = 0; foreach ($breadcrumb as $label => $href): $i++; ?>
    <?= $i > 1 ? ' / ' : '' ?><?= $href === '' ? e($label) : '<a href="' . e(url($href)) . '">' . e($label) . '</a>' ?>
  <?php endforeach; ?>
</div>

<div class="card">
  <h1><?= e($h1) ?></h1>
  <p class="muted"><?= e($lead) ?></p>
</div>

<?php foreach ($groups as $g): ?>
  <?php if (empty($g['items'])) { continue; } ?>
  <div class="section">
    <div class="section-head"><h2><?= e($g['title']) ?></h2></div>
    <div class="entry-grid">
      <?php foreach ($g['items'] as $it): ?>
        <a class="entry-card" href="<?= e(url($it['url'])) ?>">
          <h3 style="margin-bottom:2px"><?= e($it['label']) ?></h3>
          <?php if (!empty($it['meta'])): ?><p class="muted"><?= e($it['meta']) ?></p><?php endif; ?>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
<?php endforeach; ?>

<?php if (!empty($related)): ?>
  <div class="card">
    <h2>相关栏目</h2>
    <div class="chips">
      <?php foreach ($related as $r): ?>
        <a class="tag" href="<?= e(url($r['url'])) ?>"><?= e($r['label']) ?></a>
      <?php endforeach; ?>
    </div>
  </div>
<?php endif; ?>
