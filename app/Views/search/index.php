<div class="card">
  <h1>字库检索</h1>
  <form class="search-form" action="<?= e(url('search/')) ?>" method="get" role="search">
    <label class="sr-only" for="search-k">输入汉字、拼音或释义关键词</label>
    <input type="search" id="search-k" name="k" value="<?= e($kw) ?>" placeholder="输入汉字、拼音或释义关键词">
    <button class="btn" type="submit">搜索</button>
  </form>
</div>
<?php if ($kw !== ''): ?>
  <div class="card">
    <h2>「<?= e($kw) ?>」的用字结果（<?= count($chars) ?>）</h2>
    <?php if (!$chars): ?>
      <p class="muted">字库中未找到匹配用字，可尝试其他关键词。</p>
    <?php else: ?>
      <div class="table-wrap">
        <table class="data">
          <tr><th>字</th><th>拼音</th><th>五行</th><th>康熙笔画</th><th>字义</th></tr>
          <?php foreach ($chars as $c): ?>
            <tr>
              <td><a href="<?= e(url('zi/' . rawurlencode($c['char']) . '/')) ?>"><?= e($c['char']) ?></a></td>
              <td><?= e($c['pinyin']) ?></td>
              <td><?= e($c['wuxing']) ?></td>
              <td><?= (int) $c['strokes'] ?></td>
              <td class="muted"><?= e($c['meaning']) ?></td>
            </tr>
          <?php endforeach; ?>
        </table>
      </div>
    <?php endif; ?>
  </div>
  <?php if ($articles): ?>
    <div class="card">
      <h2>相关文章</h2>
      <?php foreach ($articles as $a): ?>
        <p><a href="<?= e(url('zhishi/' . rawurlencode($a['slug']) . '/')) ?>"><?= e($a['title']) ?></a>
          <span class="muted">— <?= e($a['summary']) ?></span></p>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
<?php endif; ?>
