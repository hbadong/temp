<?php
require __DIR__ . '/../app/bootstrap.php';
function t(string $label, callable $fn) {
    $t0 = microtime(true);
    $r = $fn();
    printf("%-46s %7.1f ms  %s\n", $label, (microtime(true)-$t0)*1000, is_int($r)?("n=$r"):'');
}
t('COUNT(*) qm_name', fn() => Db::value('SELECT COUNT(*) FROM qm_name'));
t('COUNT(*) qm_char', fn() => Db::value('SELECT COUNT(*) FROM qm_char WHERE status=1'));
t('ORDER BY RANDOM() qm_char LIMIT 24', fn() => count(Db::all("SELECT `char` FROM qm_char WHERE status=1 AND is_common=1 ORDER BY RANDOM() LIMIT 24")));
t('qm_name score>=90 ORDER BY score LIMIT 12', fn() => count(Db::all('SELECT id,name FROM qm_name WHERE score>=90 ORDER BY score DESC, id ASC LIMIT 12')));
t('qm_name ORDER BY score LIMIT 240', fn() => count(Db::all('SELECT id,name FROM qm_name ORDER BY score DESC, id ASC LIMIT 240')));
t('tagDefs(): GROUP BY tags LIMIT 60', fn() => count(Db::all("SELECT tags FROM qm_name WHERE tags <> '' GROUP BY tags ORDER BY COUNT(*) DESC LIMIT 60")));
t('tag COUNT LIKE %X% (单个)', fn() => Db::value('SELECT COUNT(*) FROM qm_name WHERE tags LIKE ?', ['%聪明%']));
$t0=microtime(true); for($i=0;$i<30;$i++){ Db::value('SELECT COUNT(*) FROM qm_name WHERE tags LIKE ?', ['%x'.$i.'%']); }
printf("%-46s %7.1f ms\n", 'tag COUNT LIKE ×30（/tag/ 实付）', (microtime(true)-$t0)*1000);
t('tagDefs() 全量调用一次', fn() => count(TaxonomyController::tagDefs()));
t('tagDefs() 再调一次（看有无缓存）', fn() => count(TaxonomyController::tagDefs()));
t('surname WHERE surname=丁', fn() => count(Db::all('SELECT id,name,pinyin,wuxing,score,gender FROM qm_name WHERE surname=? ORDER BY score DESC LIMIT 40',['丁'])));
t('radical_key IN (...) qm_char', fn() => count(Db::all("SELECT * FROM qm_char WHERE status=1 AND radical_key IN ('木','氵') ORDER BY is_common DESC, kangxi_strokes, char")));
