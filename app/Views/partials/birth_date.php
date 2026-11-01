<?php
/**
 * 出生日期三段选择：年 / 月 / 日
 * 用三段下拉而非 <input type="date">，避免日期格式跟随浏览器语言变化
 * （英文环境下会显示成 mm/dd/yyyy，与中文站观感不符）。
 * 提交时由 JS 合成 birth_date 隐藏字段（YYYY-MM-DD）。
 *
 * 需先设置 $bd_prefix（id 前缀，避免同页多表单冲突）。
 */
$bd_prefix = isset($bd_prefix) ? (string) $bd_prefix : 'bd-';
$bd_year = (int) date('Y');
?>
<div class="date3" data-birth-date data-target="<?= e($bd_prefix) ?>date">
  <select data-role="year" id="<?= e($bd_prefix) ?>year" aria-label="出生年份" required>
    <option value="">年</option>
    <?php for ($y = $bd_year; $y >= 1900; $y--): ?>
      <option value="<?= $y ?>"><?= $y ?> 年</option>
    <?php endfor; ?>
  </select>
  <select data-role="month" id="<?= e($bd_prefix) ?>month" aria-label="出生月份" required>
    <option value="">月</option>
    <?php for ($m = 1; $m <= 12; $m++): ?>
      <option value="<?= $m ?>"><?= $m ?> 月</option>
    <?php endfor; ?>
  </select>
  <select data-role="day" id="<?= e($bd_prefix) ?>day" aria-label="出生日期" required>
    <option value="">日</option>
    <?php for ($d = 1; $d <= 31; $d++): ?>
      <option value="<?= $d ?>"><?= $d ?> 日</option>
    <?php endfor; ?>
  </select>
</div>
<input type="hidden" name="birth_date" id="<?= e($bd_prefix) ?>date" value="">
