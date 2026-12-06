<?php
/**
 * 把 storage/qiming.sqlite 的数据搬到当前配置的 MySQL 库。
 * 用于「本地 SQLite 开发 → 生产 MySQL」的一次性迁移；同名表先清空再写入。
 * 用法：QM_DB_DRIVER=mysql php scripts/migrate_sqlite_to_mysql.php [sqlite路径]
 */
require __DIR__ . '/../app/bootstrap.php';

if (Config::get('db.driver') !== 'mysql') {
    fwrite(STDERR, "目标必须是 mysql，当前：" . Config::get('db.driver') . "\n");
    exit(1);
}

$srcPath = $argv[1] ?? __DIR__ . '/../storage/qiming.sqlite';
if (!is_file($srcPath)) {
    fwrite(STDERR, "找不到源库：{$srcPath}\n");
    exit(1);
}

$src = new PDO('sqlite:' . $srcPath, null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$dst = Db::pdo();

$tables = ['qm_char', 'qm_surname', 'qm_poem', 'qm_name', 'qm_char_page',
           'qm_article', 'qm_order', 'qm_search_log', 'qm_admin'];

foreach ($tables as $t) {
    $srcCols = array_column($src->query("PRAGMA table_info(`{$t}`)")->fetchAll(), 'name');
    if (!$srcCols) {
        echo "{$t}: 源库无此表，跳过\n";
        continue;
    }
    $dstCols = array_column($dst->query("SHOW COLUMNS FROM `{$t}`")->fetchAll(), 'Field');
    $cols = array_values(array_intersect($srcCols, $dstCols));
    $rows = $src->query('SELECT `' . implode('`,`', $cols) . "` FROM `{$t}`")->fetchAll();

    $dst->exec("DELETE FROM `{$t}`");
    $ph = implode(',', array_fill(0, count($cols), '?'));
    $st = $dst->prepare('INSERT INTO `' . $t . '` (`' . implode('`,`', $cols) . "`) VALUES ({$ph})");

    $ok = 0;
    $skip = 0;
    $dst->beginTransaction();
    foreach ($rows as $r) {
        $vals = [];
        foreach ($cols as $c) {
            $vals[] = $r[$c];
        }
        try {
            $st->execute($vals);
            $ok++;
        } catch (Throwable $e) {
            $skip++;
        }
    }
    $dst->commit();
    echo "{$t}: 源 " . count($rows) . " 行 → 写入 {$ok} 行" . ($skip ? "（跳过 {$skip}）" : '') . "\n";
}
echo "迁移完成\n";
