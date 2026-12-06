<?php
/**
 * 可见面包屑。与 layouts/main.php 输出的 BreadcrumbList JSON-LD 共用 $breadcrumb 这一份数据，
 * 避免「可见层级」和「结构化数据层级」各说各话（搜索引擎会读到两套互相矛盾的层级）。
 * $breadcrumb 形如 ['首页' => '/', '名字大全' => '/mingzi/', '丁海哲' => '']，
 * 值为 '' 表示当前页（不可点）。
 */
if (empty($breadcrumb)) {
    return;
}
?>
<div class="breadcrumb">
  <?php $i = 0; foreach ($breadcrumb as $label => $href): $i++; ?>
    <?= $i > 1 ? ' / ' : '' ?><?= $href === '' ? e($label) : '<a href="' . e(url($href)) . '">' . e($label) . '</a>' ?>
  <?php endforeach; ?>
</div>
