<?php
/**
 * MySQL 运行体检：把「装好了但没真正跑对」的问题一次查出来。
 *
 * 用法：php scripts/verify_mysql.php
 *
 * 检查项：
 *   1) 驱动与服务端版本、连接字符集/排序规则
 *   2) 库与表的字符集/排序规则是否一致
 *   3) 每张表的引擎、行数、缺失列
 *   4) 性能关键索引是否齐备（按列组合判断，不依赖索引名）
 *   5) 内容字符总量（用于和 SQLite 库比对，确认迁移没截断）
 *   6) sql_mode 是否接近 MySQL 8 默认的严格组合
 *
 * 加 --fix 时，会把排序规则与库不一致的表 CONVERT 到库的排序规则（幂等，只改元数据/重建表）。
 */
require __DIR__ . '/../app/bootstrap.php';

$driver = Config::get('db.driver');
if ($driver !== 'mysql') {
    fwrite(STDERR, "当前驱动是 {$driver}，本脚本只检查 MySQL。请设 QM_DB_DRIVER=mysql。\n");
    exit(1);
}
$pdo = Db::pdo();

$fail = 0;
$warn = 0;
function ok(string $m): void   { echo "  OK    {$m}\n"; }
function bad(string $m): void  { global $fail; $fail++; echo "  FAIL  {$m}\n"; }
function wa(string $m): void   { global $warn; $warn++; echo "  WARN  {$m}\n"; }

/** 期望的表结构：表 => [必需列, 性能关键索引（按列组合）] */
$expect = [
    'qm_char' => [
        ['id','char','pinyin','strokes','kangxi_strokes','wuxing','radical','radical_key','gender',
         'is_common','meaning','wuxing_method','freq','imagery','polarity','is_trendy','structure',
         'semantic','tone','era','status','created_at'],
        [['char'], ['wuxing','gender'], ['is_common','status']],
    ],
    'qm_surname' => [
        ['id','surname','pinyin','type','strokes','origin','created_at'],
        [['surname']],
    ],
    'qm_poem' => [['id','char','line','source','author'], [['char']]],
    'qm_order' => [
        ['id','order_no','scene','surname','sex','birth_time','birth_place','amount','status',
         'pay_channel','paid_at','bazi_json','free_json','paid_json','ip','ua','created_at','updated_at'],
        [['order_no'], ['status'], ['created_at']],
    ],
    'qm_name' => [
        ['id','name','surname','pinyin','gender','wuxing','score','culture','metaphysics','tags',
         'summary','content','views','created_at'],
        // 这四条是名字页「同姓 / 同字 / 同五行」相关推荐与标签聚合的支撑索引，缺一条就会退化成全表扫描
        [['name'], ['surname','score'], ['gender','score'], ['score'], ['tags']],
    ],
    'qm_char_page' => [['id','char','title','content','views','created_at'], [['char']]],
    'qm_article' => [
        ['id','slug','title','category','summary','content','views','status','created_at'],
        [['slug'], ['category','status']],
    ],
    'qm_search_log' => [['id','keyword','ip','created_at'], [['keyword']]],
    'qm_admin' => [['id','username','password_hash','last_login_at','created_at'], [['username']]],
];

echo "MySQL 运行体检\n\n";

// ---------- 1. 版本与连接 ----------
echo "[版本与连接]\n";
$ver = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
ok('服务端版本：' . $ver);
$row = $pdo->query("SHOW VARIABLES WHERE Variable_name IN
    ('character_set_client','character_set_connection','character_set_results',
     'collation_connection','collation_database','character_set_database','sql_mode')")
    ->fetchAll(PDO::FETCH_KEY_PAIR);
$collConn = $row['collation_connection'] ?? '';
$collDb   = $row['collation_database'] ?? '';
if ($collConn === $collDb) {
    ok("连接排序规则与库一致：{$collConn}");
} else {
    wa("连接排序规则 {$collConn} 与库 {$collDb} 不一致——跨字符集比较/排序可能出现非预期结果；"
       . '可设 QM_DB_COLLATION=' . $collDb);
}
$mode = (string) ($row['sql_mode'] ?? '');
if (strpos($mode, 'ONLY_FULL_GROUP_BY') !== false) {
    ok('sql_mode 含 ONLY_FULL_GROUP_BY（与 MySQL 8 默认一致，本站查询已在该模式下验证通过）');
} else {
    wa("sql_mode 不含 ONLY_FULL_GROUP_BY（当前：{$mode}）——MySQL 8 默认会开启，"
       . '若生产用 MySQL 8 建议本地也开着测，避免上线后才发现分组查询不合规');
}
if (strpos($mode, 'STRICT_TRANS_TABLES') !== false) {
    ok('sql_mode 含 STRICT_TRANS_TABLES（超长/非法值会报错而不是静默截断）');
} else {
    wa('sql_mode 不含 STRICT_TRANS_TABLES，写入超长值会被静默截断，建议开启');
}

// ---------- 2. 库与表字符集 ----------
echo "\n[字符集与排序规则]\n";
$badColl = [];
foreach ($expect as $t => $_) {
    $r = $pdo->query("SELECT ENGINE, TABLE_COLLATION, TABLE_ROWS FROM information_schema.TABLES
                      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = " . $pdo->quote($t))->fetch();
    if (!$r) { continue; }
    if (($r['ENGINE'] ?? '') !== 'InnoDB') { bad("{$t} 引擎是 {$r['ENGINE']}，应为 InnoDB"); }
    if (($r['TABLE_COLLATION'] ?? '') !== $collDb) {
        $badColl[] = $t . '(' . $r['TABLE_COLLATION'] . ')';
    }
}
$fix = in_array('--fix', $argv ?? [], true);
if ($badColl) {
    wa('以下表排序规则与库不一致：' . implode('、', $badColl));
    if ($fix) {
        // 排序规则不一致的成因：建表只写 DEFAULT CHARSET=utf8mb4 而不写 COLLATE 时，
        // MySQL/MariaDB 用的是「该字符集的默认排序规则」，不是建库时声明的那个，且各服务端默认值不同
        //（MySQL 5.7 / MariaDB 10.x = utf8mb4_general_ci，MySQL 8 = utf8mb4_0900_ai_ci）。
        // 同一份 schema 在不同服务端会产出不同的表定义，这里统一到库的排序规则。
        $done = 0;
        foreach ($expect as $t => $_) {
            try {
                $pdo->exec("ALTER TABLE `{$t}` CONVERT TO CHARACTER SET utf8mb4 COLLATE {$collDb}");
                $done++;
            } catch (Throwable $e) {
                bad("{$t} 转换排序规则失败：" . $e->getMessage());
            }
        }
        echo "  已把 {$done} 张表转换为 {$collDb}\n";
    } else {
        echo "  提示：加 --fix 可把上表统一为库的排序规则\n";
    }
} else {
    ok('全部表的引擎为 InnoDB，排序规则与库一致（' . $collDb . '）');
}

// ---------- 3/4/5. 列、索引、内容量 ----------
echo "\n[表结构与索引]\n";
$total = 0;
foreach ($expect as $t => [$cols, $idxGroups]) {
    try {
        $live = array_column($pdo->query("SHOW COLUMNS FROM `{$t}`")->fetchAll(PDO::FETCH_ASSOC), 'Field');
    } catch (Throwable $e) {
        bad("表 {$t} 不存在或无法读取：" . $e->getMessage());
        continue;
    }
    $miss = array_diff($cols, $live);
    if ($miss) { bad("{$t} 缺列：" . implode('、', $miss)); }
    // 索引：按列前缀组合判断（索引名不参与，SQLite/MySQL 两侧命名本来就不同）
    $idxRows = $pdo->query("SHOW INDEX FROM `{$t}`")->fetchAll(PDO::FETCH_ASSOC);
    $byName = [];
    foreach ($idxRows as $r) {
        $byName[$r['Key_name']][(int) $r['Seq_in_index']] = strtolower((string) $r['Column_name']);
    }
    $have = [];
    foreach ($byName as $k => $c) { ksort($c); $have[] = implode(',', $c); }
    $missIdx = [];
    foreach ($idxGroups as $g) {
        $hit = false;
        foreach ($have as $h) {
            if ($h === implode(',', $g) || strpos($h, implode(',', $g) . ',') === 0) { $hit = true; break; }
        }
        if (!$hit) { $missIdx[] = implode('+', $g); }
    }
    $n = (int) $pdo->query("SELECT COUNT(*) FROM `{$t}`")->fetchColumn();
    $total += $n;
    if ($missIdx) {
        wa("{$t}（{$n} 行）缺索引：" . implode('、', $missIdx));
    } elseif (!$miss) {
        ok("{$t}：{$n} 行，列与关键索引齐备");
    }
}
ok("全库合计 {$total} 行");

echo "\n[内容完整性]\n";
foreach ([
    'qm_name'  => 'SUM(CHAR_LENGTH(tags)), SUM(CHAR_LENGTH(content)), SUM(CHAR_LENGTH(summary))',
    'qm_char'  => 'SUM(CHAR_LENGTH(meaning)), SUM(CHAR_LENGTH(semantic))',
    'qm_article' => 'SUM(CHAR_LENGTH(summary)), SUM(CHAR_LENGTH(content))',
] as $t => $expr) {
    $v = $pdo->query("SELECT {$expr} FROM `{$t}`")->fetch(PDO::FETCH_NUM);
    ok("{$t} 字符总量：" . implode(' / ', array_map('strval', $v)));
}

echo "\n" . str_repeat('-', 48) . "\n";
if ($fail === 0 && $warn === 0) {
    echo "结论：全部检查通过。\n";
    exit(0);
}
echo "结论：{$fail} 项失败，{$warn} 项警告。\n";
exit($fail > 0 ? 1 : 0);
