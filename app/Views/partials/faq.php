<?php if (!empty($faq)): ?>
  <div class="section">
    <div class="section-head"><h2>常见问题</h2></div>
    <div class="faq">
      <?php foreach ($faq as $i => $f): ?>
        <details class="faq-item"<?= $i === 0 ? ' open' : '' ?>>
          <summary><?= e($f['q']) ?></summary>
          <div class="faq-body"><p><?= e($f['a']) ?></p></div>
        </details>
      <?php endforeach; ?>
    </div>
  </div>
<?php endif; ?>
