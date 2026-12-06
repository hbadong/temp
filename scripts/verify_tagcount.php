<?php
require __DIR__ . '/../app/bootstrap.php';
$defs = TaxonomyController::tagDefs();
$new = [];
$ref = new ReflectionMethod('TaxonomyController', 'tagCounts');
$ref->setAccessible(true);
$new = $ref->invoke(null);
$bad = 0;
foreach ($defs as $slug => $d) {
    if ($d['type'] !== 'name') continue;
    $old = (int) Db::value('SELECT COUNT(*) FROM qm_name WHERE tags LIKE ?', ['%' . $d['value'] . '%']);
    $cur = $new[$d['value']] ?? 0;
    if ($old !== $cur) { printf("差异 %-12s 旧LIKE=%d 新聚合=%d\n", $d['value'], $old, $cur); $bad++; }
}
printf("名字标签比对完成：%d 个，差异 %d 个\n", count(array_filter($defs, fn($d) => $d['type'] === 'name')), $bad);
