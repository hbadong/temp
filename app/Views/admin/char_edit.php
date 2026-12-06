<?php $r = $row ?: []; $v = fn($k, $d = '') => e((string) ($r[$k] ?? $d)); ?>
<h1><?= $row ? '编辑汉字：' . e($r['char']) : '新增汉字' ?></h1>
<form class="card" method="post" action="<?= e(url('admin/char/save')) ?>">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= (int) ($r['id'] ?? 0) ?>">
  <div class="edit-grid">
    <label>汉字 *<input type="text" name="char" maxlength="1" required value="<?= $v('char') ?>"></label>
    <label>拼音<input type="text" name="pinyin" value="<?= $v('pinyin') ?>" placeholder="如 lǐ"></label>
    <label>简体笔画<input type="number" name="strokes" min="0" value="<?= $v('strokes', '0') ?>"></label>
    <label>康熙笔画<input type="number" name="kangxi_strokes" min="0" value="<?= $v('kangxi_strokes', '0') ?>"></label>
    <label>五行<input type="text" name="wuxing" value="<?= $v('wuxing') ?>" placeholder="金木水火土"></label>
    <label>五行判定法<input type="text" name="wuxing_method" value="<?= $v('wuxing_method') ?>"></label>
    <label>部首<input type="text" name="radical" value="<?= $v('radical') ?>"></label>
    <label>部首键<input type="text" name="radical_key" value="<?= $v('radical_key') ?>"></label>
    <label>性别倾向<input type="text" name="gender" value="<?= $v('gender') ?>" placeholder="m / f / u"></label>
    <label>结构<input type="text" name="structure" value="<?= $v('structure') ?>"></label>
    <label>声调<input type="text" name="tone" value="<?= $v('tone') ?>"></label>
    <label>感情色彩<input type="text" name="polarity" value="<?= $v('polarity') ?>"></label>
    <label>使用频次<input type="number" name="freq" min="0" value="<?= $v('freq', '0') ?>">
      <small class="muted">四档：150 低频 / 300 中频 / 600 常见 / 1000 近年流行。保存时会按年代感自动校正。</small>
    </label>
    <label>常用字
      <select name="is_common">
        <option value="1" <?= (int) ($r['is_common'] ?? 0) === 1 ? 'selected' : '' ?>>是</option>
        <option value="0" <?= (int) ($r['is_common'] ?? 0) === 0 ? 'selected' : '' ?>>否</option>
      </select>
    </label>
    <label>年代感
      <?php $__era = (string) ($r['era'] ?? 'classic'); ?>
      <select name="era">
        <option value="classic" <?= $__era === 'classic' ? 'selected' : '' ?>>古典常用</option>
        <option value="modern"  <?= $__era === 'modern'  ? 'selected' : '' ?>>近年流行（网红字）</option>
        <option value="dated"   <?= $__era === 'dated'   ? 'selected' : '' ?>>偏上一代</option>
      </select>
      <small class="muted">选「近年流行」时字频自动置为 1000；改为其他值时若字频为 1000，回落到 600（原值不保留，需手动改回）。</small>
    </label>
    <label>状态
      <select name="status">
        <option value="1" <?= (int) ($r['status'] ?? 1) === 1 ? 'selected' : '' ?>>上架</option>
        <option value="0" <?= (int) ($r['status'] ?? 1) === 0 ? 'selected' : '' ?>>下架</option>
      </select>
    </label>
  </div>
  <label class="block">字义<input type="text" name="meaning" maxlength="500" value="<?= $v('meaning') ?>"></label>
  <label class="block">意象<input type="text" name="imagery" maxlength="200" value="<?= $v('imagery') ?>"></label>
  <label class="block">语义标签<input type="text" name="semantic" maxlength="200" value="<?= $v('semantic') ?>"></label>
  <p style="margin-top:16px">
    <button class="btn" type="submit">保存</button>
    <a href="<?= e(url('admin/chars/')) ?>">返回列表</a>
  </p>
  <p class="muted">带 * 为必填。保存后字库页面与整页缓存会同步刷新。</p>
</form>
