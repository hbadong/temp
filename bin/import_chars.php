<?php
/**
 * 字库增量导入与校验。
 *
 * 用法：
 *   php bin/import_chars.php --file=data/new_chars.tsv            只校验，不改任何数据（推荐先跑这个）
 *   php bin/import_chars.php --file=data/new_chars.tsv --apply    校验通过后写入数据库
 *   php bin/import_chars.php --template                           打印一行格式示例
 *
 * 数据格式（每行一条，竖线分隔，UTF-8）：
 *   字|拼音|笔画|部首键|性别|字义
 *   芊|qiān|6|cao|f|草木茂盛，生机盎然
 *
 * 校验项（任一不过该行不入库）：
 *   1. 字段数必须为 6
 *   2. 「字」必须是单个汉字
 *   3. 「拼音」非空，只允许字母与声调符号
 *   4. 「笔画」为 1-64 的整数
 *   5. 「部首键」必须在站内部首表内
 *   6. 「性别」为 f / m / u
 *   7. 「字义」非空且 4-60 字
 *   8. 与库内已有字不重复
 *   9. 文件内部不重复
 *
 * 康熙笔画按站内统一口径换算（与 bin/build_data.php 的 $radicalFix 一致），
 * 五行按部首归类赋值，保证新字与存量字同一套规则。
 */

require __DIR__ . '/../app/bootstrap.php';

$args   = $argv ?? [];
$file   = '';
$apply  = false;
foreach ($args as $a) {
    if ($a === '--apply')          { $apply = true; }
    if ($a === '--template')       { echo "芊|qiān|6|cao|f|草木茂盛，生机盎然\n"; exit(0); }
    if (str_starts_with($a, '--file=')) { $file = substr($a, 7); }
}
if ($file === '') {
    fwrite(STDERR, "缺少 --file=路径。用 --template 可看一行示例。\n");
    exit(1);
}
if (!is_file($file)) {
    fwrite(STDERR, "文件不存在：{$file}\n");
    exit(1);
}

// 站内口径：部首键 -> 部首字、五行、康熙笔画修正
$radicalName = [
    'cao'=>'艹','mu'=>'木','zhu'=>'竹','he'=>'禾','si'=>'糸','jinbu'=>'巾','zhou'=>'舟','gong'=>'弓',
    'huo'=>'日/火','xin'=>'心','li'=>'立','nv'=>'女','mueye'=>'目',
    'tu'=>'土','shan'=>'山','shi'=>'石','tian'=>'田','fu'=>'阝','yu'=>'玉','mian'=>'宀','yang'=>'羊',
    'jin'=>'金','jinp'=>'钅','dao'=>'刀/刂','li2'=>'力','kou'=>'口','yan'=>'言','bei'=>'贝','bai'=>'白','you'=>'酉',
    'shuip'=>'氵','shui'=>'水','yurain'=>'雨','zi'=>'子','yue'=>'月','yufish'=>'鱼','xuan'=>'玄',
];
$radicalWx  = [
    'cao'=>'木','mu'=>'木','zhu'=>'木','he'=>'木','si'=>'木','jinbu'=>'木','zhou'=>'木','gong'=>'木',
    'huo'=>'火','xin'=>'火','li'=>'火','nv'=>'火','mueye'=>'火',
    'tu'=>'土','shan'=>'土','shi'=>'土','tian'=>'土','fu'=>'土','yu'=>'土','mian'=>'土','yang'=>'土',
    'jin'=>'金','jinp'=>'金','dao'=>'金','li2'=>'金','kou'=>'金','yan'=>'金','bei'=>'金','bai'=>'金','you'=>'金',
    'shuip'=>'水','shui'=>'水','yurain'=>'水','zi'=>'水','yue'=>'水','yufish'=>'水','xuan'=>'水',
];
$radicalFix = ['cao'=>3, 'shuip'=>1, 'jinp'=>3];

$lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
if ($lines === false || !$lines) {
    fwrite(STDERR, "文件为空。\n"); exit(1);
}

$have = [];
foreach (Db::all('SELECT `char` FROM qm_char') as $r) { $have[$r['char']] = true; }

$ok = [];      // 通过校验、待写入
$bad = [];     // [行号, 原文, 原因]
$seen = [];    // 文件内去重

foreach ($lines as $i => $raw) {
    $no = $i + 1;
    $line = trim($raw);
    if ($line === '' || $line[0] === '#') { continue; }

    $f = explode('|', $line);
    if (count($f) !== 6) {
        $bad[] = [$no, $line, '字段数应为 6，实际 ' . count($f)]; continue;
    }
    [$c, $py, $st, $rad, $g, $mean] = array_map('trim', $f);

    if (!preg_match('/^[\x{4e00}-\x{9fa5}]$/u', $c)) {
        $bad[] = [$no, $line, '「字」不是单个汉字：' . $c]; continue;
    }
    if (!preg_match('/^[a-zA-Zāáǎàēéěèīíǐìōóǒòūúǔùǖǘǚǜüńňǹḿ]+$/u', $py)) {
        $bad[] = [$no, $line, '拼音格式异常：' . $py]; continue;
    }
    if (!preg_match('/^\d+$/', $st) || (int)$st < 1 || (int)$st > 64) {
        $bad[] = [$no, $line, '笔画应为 1-64 的整数：' . $st]; continue;
    }
    if (!isset($radicalName[$rad])) {
        $bad[] = [$no, $line, '部首键不在站内表内：' . $rad];
        continue;
    }
    if (!in_array($g, ['f', 'm', 'u'], true)) {
        $bad[] = [$no, $line, '性别应为 f/m/u：' . $g]; continue;
    }
    $len = mb_strlen($mean);
    if ($len < 4 || $len > 60) {
        $bad[] = [$no, $line, '字义长度应为 4-60 字，实际 ' . $len]; continue;
    }
    if (isset($seen[$c])) {
        $bad[] = [$no, $line, '与第 ' . $seen[$c] . ' 行重复：' . $c]; continue;
    }
    if (isset($have[$c])) {
        $bad[] = [$no, $line, '库中已存在：' . $c]; continue;
    }
    $seen[$c] = $no;

    $ok[] = [
        'char'           => $c,
        'pinyin'         => $py,
        'strokes'        => (int) $st,
        'kangxi_strokes' => (int) $st + ($radicalFix[$rad] ?? 0),
        'wuxing'         => $radicalWx[$rad],
        'radical'        => $radicalName[$rad],
        'radical_key'    => $rad,
        'gender'         => $g,
        'is_common'      => 0,
        'meaning'        => $mean,
        'wuxing_method'  => 'radical',
        'freq'           => 150,
        'imagery'        => '',
        'polarity'       => 'positive',
        'structure'      => '',
        'semantic'       => '',
        'tone'           => '中',
        'era'            => 'classic',
        'status'         => 1,
    ];
}

// ---- 报告 ----
echo "文件：{$file}\n";
echo '总行数：' . count($lines) . "，通过：" . count($ok) . '，未通过：' . count($bad) . "\n";

if ($ok) {
    echo "\n通过示例（前 5 条）：\n";
    foreach (array_slice($ok, 0, 5) as $r) {
        printf("  %s  %s  %d画  康熙%d画  %s行  %s\n",
            $r['char'], $r['pinyin'], $r['strokes'], $r['kangxi_strokes'], $r['wuxing'], $r['meaning']);
    }
    // 五行分布，便于确认这批字是否偏向某一类
    $dist = [];
    foreach ($ok as $r) { $dist[$r['wuxing']] = ($dist[$r['wuxing']] ?? 0) + 1; }
    ksort($dist);
    echo "\n五行分布：" . implode('  ', array_map(fn($k, $v) => "{$k}={$v}", array_keys($dist), $dist)) . "\n";
}

if ($bad) {
    echo "\n未通过明细（最多显示 30 条）：\n";
    foreach (array_slice($bad, 0, 30) as [$no, $line, $why]) {
        echo "  第 {$no} 行：{$why}\n";
        echo "    {$line}\n";
    }
    if (count($bad) > 30) { echo '  ……另有 ' . (count($bad) - 30) . " 条\n"; }
}

if (!$apply) {
    echo "\n（仅校验，未写入。确认无误后加 --apply 入库。）\n";
    exit($bad ? 2 : 0);
}

if (!$ok) {
    echo "\n没有可写入的记录。\n"; exit(2);
}

foreach ($ok as $r) {
    $r['created_at'] = date('Y-m-d H:i:s');
    Db::insert('qm_char', $r);
}
echo "\n已写入 " . count($ok) . " 条。当前字库总数："
    . Db::value('SELECT COUNT(*) FROM qm_char WHERE status = 1') . "\n";
echo "注意：bin/build_data.php 的内嵌 TSV 未同步，重新生成数据会覆盖本次导入。\n";
echo "      如需永久保留，请把本次文件的内容并入 build_data.php 的 TSV 段。\n";
exit(0);
