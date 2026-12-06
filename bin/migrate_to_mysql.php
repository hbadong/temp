<?php
/**
 * 把 SQLite 库整体迁移到 MySQL。
 *
 * 用法：QM_DB_DRIVER=mysql php bin/migrate_to_mysql.php [sqlite文件路径]
 *
 * 用途：本地/沙箱一直用 SQLite 跑，切到 MySQL 时不必重新生成内容——
 * 直接整表搬迁即可。主键 id 原样保留，因为名字页 URL（/mingzi/{id}/）
 * 与 sitemap 都依赖 id 稳定。
 *
 * 幂等：目标表先清空再写入，可重复执行。
 *
 * 两处刻意的设计：
 *  1) 批量插入失败时退回逐行插入，把坏行单独报出来。整批一起失败会丢掉
 *     整批数据却看不出是哪一行的问题。
 *  2) 迁移后自动核对：逐表比对行数、文本列的字符总量、数值列的合计。
 *     这一步是为了抓「静默截断」——目标列比源数据窄时，非严格模式下 MySQL
 *     会截断而不报错，只看「插入成功」是发现不了的。核对不过就非零退出。
 */
require __DIR__ . '/../app/bootstrap.php';

$src = $argv[1] ?? (string) Config::get('db.sqlite');
if (Config::get('db.driver') !== 'mysql') {
    fwrite(STDERR, "当前 db.driver 不是 mysql，先设置 QM_DB_DRIVER=mysql\n");
    exit(1);
}
if (!is_file($src)) {
    fwrite(STDERR, "找不到 SQLite 库：{$src}\n");
    exit(1);
}

$tables = ['qm_char', 'qm_surname', 'qm_poem', 'qm_article', 'qm_char_page',
           'qm_name', 'qm_order', 'qm_search_log', 'qm_admin'];

/**
 * 迁移后要核对的内容列。
 * text 列比字符总量（SQLite 的 LENGTH 与 MySQL 的 CHAR_LENGTH 都按字符数），
 * num  列比合计值。只列真正承载内容的列，避免把自增主键之类也算进去。
 */
$verify = [
    'qm_char'       => ['text' => ['char','pinyin','wuxing','radical','radical_key','meaning','semantic','imagery','structure','tone','era','wuxing_method'],
                        'num'  => ['strokes','kangxi_strokes','freq']],
    'qm_surname'    => ['text' => ['surname','pinyin','strokes','origin'], 'num' => ['type']],
    'qm_poem'       => ['text' => ['char','line','source','author'], 'num' => []],
    'qm_name'       => ['text' => ['name','surname','pinyin','wuxing','tags','summary','content'],
                        'num'  => ['score','culture','metaphysics','views']],
    'qm_char_page'  => ['text' => ['char','title','content'], 'num' => ['views']],
    'qm_article'    => ['text' => ['slug','title','category','summary','content'], 'num' => ['views','status']],
    'qm_order'      => ['text' => ['order_no','scene','surname','birth_place','pay_channel','bazi_json','free_json','paid_json','ip','ua'],
                        'num'  => ['sex','amount','status']],
    'qm_search_log' => ['text' => ['keyword','ip'], 'num' => []],
    'qm_admin'      => ['text' => ['username','password_hash'], 'num' => []],
];

$lite = new PDO('sqlite:' . $src, null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$my = Db::pdo();
$total = 0;
$rowFailures = [];   // 逐行插入失败的记录
$problems = [];      // 迁移后核对不通过的项

foreach ($tables as $t) {
    try {
        $srcCols = array_column($lite->query("PRAGMA table_info(`{$t}`)")->fetchAll(), 'name');
    } catch (Throwable $e) {
        echo "跳过 {$t}：源库无此表\n";
        continue;
    }
    if (!$srcCols) {
        echo "跳过 {$t}：源库无此表\n";
        continue;
    }
    $dstCols = array_column($my->query("SHOW COLUMNS FROM `{$t}`")->fetchAll(PDO::FETCH_ASSOC), 'Field');
    $cols = array_values(array_intersect($srcCols, $dstCols));
    if (!$cols) {
        echo "跳过 {$t}：无公共列\n";
        continue;
    }
    $quoted = array_map(static fn($c) => '`' . str_replace('`', '', (string) $c) . '`', $cols);
    $list = implode(',', $quoted);
    $idCol = in_array('id', $cols, true) ? 'id' : $cols[0];

    $rows = $lite->query("SELECT {$list} FROM `{$t}`")->fetchAll();
    $my->beginTransaction();
    $my->exec("DELETE FROM `{$t}`");
    $ph = '(' . implode(',', array_fill(0, count($cols), '?')) . ')';
    $ok = 0;

    foreach (array_chunk($rows, 200) as $part) {
        $vals = [];
        foreach ($part as $r) {
            foreach ($cols as $c) {
                $vals[] = $r[$c];
            }
        }
        try {
            $st = $my->prepare("INSERT INTO `{$t}` ({$list}) VALUES " . implode(',', array_fill(0, count($part), $ph)));
            $st->execute($vals);
            $ok += count($part);
        } catch (Throwable $e) {
            // 整批失败：退回逐行插入，把坏行挑出来单独报
            $one = $my->prepare("INSERT INTO `{$t}` ({$list}) VALUES {$ph}");
            foreach ($part as $r) {
                $v = [];
                foreach ($cols as $c) { $v[] = $r[$c]; }
                try {
                    $one->execute($v);
                    $ok++;
                } catch (Throwable $e2) {
                    $rowFailures[] = sprintf('%s.%s=%s：%s', $t, $idCol, (string) $r[$idCol], $e2->getMessage());
                }
            }
        }
    }
    $my->commit();
    $total += $ok;
    printf("%-14s 迁移 %6d 行%s\n", $t, $ok, $ok === count($rows) ? '' : '（源 ' . count($rows) . ' 行）');

    // ---- 迁移后核对 ----
    $srcN = (int) $lite->query("SELECT COUNT(*) FROM `{$t}`")->fetchColumn();
    $dstN = (int) $my->query("SELECT COUNT(*) FROM `{$t}`")->fetchColumn();
    if ($srcN !== $dstN) {
        $problems[] = "{$t} 行数不一致：SQLite {$srcN} / MySQL {$dstN}";
    }
    foreach (($verify[$t]['text'] ?? []) as $c) {
        if (!in_array($c, $cols, true)) { continue; }
        $q = '`' . str_replace('`', '', $c) . '`';
        $a = (int) $lite->query("SELECT SUM(LENGTH({$q})) FROM `{$t}`")->fetchColumn();
        $b = (int) $my->query("SELECT SUM(CHAR_LENGTH({$q})) FROM `{$t}`")->fetchColumn();
        if ($a !== $b) {
            $problems[] = "{$t}.{$c} 字符总量不一致：SQLite {$a} / MySQL {$b}（差 " . ($b - $a) . '）';
        }
    }
    foreach (($verify[$t]['num'] ?? []) as $c) {
        if (!in_array($c, $cols, true)) { continue; }
        $q = '`' . str_replace('`', '', $c) . '`';
        $a = (float) $lite->query("SELECT SUM({$q}) FROM `{$t}`")->fetchColumn();
        $b = (float) $my->query("SELECT SUM({$q}) FROM `{$t}`")->fetchColumn();
        if (abs($a - $b) > 0.01) {
            $problems[] = "{$t}.{$c} 合计不一致：SQLite {$a} / MySQL {$b}";
        }
    }
}

echo "\n迁移完成，共 {$total} 行。\n";

if ($rowFailures) {
    echo "\n逐行插入失败 " . count($rowFailures) . " 条：\n";
    foreach (array_slice($rowFailures, 0, 20) as $f) {
        echo "  {$f}\n";
    }
    if (count($rowFailures) > 20) {
        echo '  ...还有 ' . (count($rowFailures) - 20) . " 条\n";
    }
}

if ($problems) {
    echo "\n核对不通过 " . count($problems) . " 项：\n";
    foreach ($problems as $p) {
        echo "  {$p}\n";
    }
    fwrite(STDERR, "\n迁移未通过核对，请先处理上面的差异再切流量。\n");
    exit(1);
}

if ($rowFailures) {
    fwrite(STDERR, "\n存在插入失败的行，迁移未通过。\n");
    exit(1);
}

echo "核对通过：行数、文本字符总量、数值合计与源库一致。\n";
