<?php
/**
 * 引擎回归测试：排盘、五格、数理、五行、打分、生成。
 * 运行：php tests/engine_test.php
 */
require __DIR__ . '/../app/bootstrap.php';

$passed = 0;
$failed = 0;
function check(string $name, bool $ok, string $detail = ''): void
{
    global $passed, $failed;
    if ($ok) { $passed++; echo "  PASS  {$name}\n"; }
    else { $failed++; echo "  FAIL  {$name}" . ($detail !== '' ? "  → {$detail}" : '') . "\n"; }
}

echo "引擎回归测试\n\n";

// ---------- 1. 四柱排盘 ----------
echo "[排盘]\n";
$cases = [
    ['2024-05-20 10:00', '甲辰 己巳 甲申 己巳', '龙'],
    ['2000-01-01 12:00', '己卯 丙子 戊午 戊午', '兔'],
    ['1949-10-01 15:00', '己丑 癸酉 甲子 壬申', '牛'],
    // 立春边界：2024 年立春为 02-04 16:21，未过立春仍按上一年计
    ['2024-02-04 12:00', '癸卯 乙丑 戊戌 戊午', '兔'],
    ['2024-02-04 20:00', '甲辰 丙寅 戊戌 壬戌', '龙'],
];
foreach ($cases as [$dt, $expect, $sx]) {
    $b = Bazi::compute($dt);
    check("排盘 {$dt} → {$expect}", $b['bazi'] === $expect, '实际 ' . $b['bazi']);
    check("生肖 {$dt} → {$sx}", $b['shengxiao'] === $sx, '实际 ' . $b['shengxiao']);
}

// 立春换年必须与农历正月初一不同：2024 春节为 02-10
$b = Bazi::compute('2024-02-08 12:00');
check('立春后春节前属甲辰年（按节气换年，非正月初一）', strpos($b['bazi'], '甲辰') === 0, $b['bazi']);

// ---------- 2. 五行生克 ----------
echo "\n[五行]\n";
check('木生火', Wuxing::SHENG['木'] === '火');
check('水生木', Wuxing::SHENG['水'] === '木');
check('木克土', Wuxing::KE['木'] === '土');
check('十神类别：甲见丙为食伤', Wuxing::tenGod('甲', '丙') === '食伤', Wuxing::tenGod('甲', '丙'));
check('十神类别：甲见癸为印星', Wuxing::tenGod('甲', '癸') === '印星', Wuxing::tenGod('甲', '癸'));
check('具体十神：甲见丙为食神', Wuxing::tenGodDetail('甲', '丙') === '食神', Wuxing::tenGodDetail('甲', '丙'));
check('具体十神：甲见丁为伤官', Wuxing::tenGodDetail('甲', '丁') === '伤官', Wuxing::tenGodDetail('甲', '丁'));
check('具体十神：甲见庚为七杀', Wuxing::tenGodDetail('甲', '庚') === '七杀', Wuxing::tenGodDetail('甲', '庚'));
check('具体十神：甲见辛为正官', Wuxing::tenGodDetail('甲', '辛') === '正官', Wuxing::tenGodDetail('甲', '辛'));
check('具体十神：甲见乙为劫财', Wuxing::tenGodDetail('甲', '乙') === '劫财', Wuxing::tenGodDetail('甲', '乙'));
check('具体十神：甲见己为正财', Wuxing::tenGodDetail('甲', '己') === '正财', Wuxing::tenGodDetail('甲', '己'));

// ---------- 3. 81 数理 ----------
echo "\n[数理]\n";
$ji = 0;
$xiong = 0;
for ($i = 1; $i <= 81; $i++) {
    $r = Shuli::judge($i);
    if (!isset($r['level']) || !isset($r['name'])) {
        check("数理 {$i} 有完整定义", false);
    }
    if (($r['level'] ?? '') === '吉') { $ji++; } else { $xiong++; }
}
check('81 数理全部有定义', true);
check("吉数 {$ji} / 凶数 {$xiong} 合计 81", $ji + $xiong === 81, "合计 " . ($ji + $xiong));
// 五格剖象法通行规则：超过 81 者减 80
check('数理归一 82 → 2（减 80 规则）', Shuli::normalize(82) === 2, (string) Shuli::normalize(82));
check('数理归一 162 → 2', Shuli::normalize(162) === 2, (string) Shuli::normalize(162));
check('数理归一 81 → 81', Shuli::normalize(81) === 81, (string) Shuli::normalize(81));

// ---------- 4. 五格（单/复姓 × 单/双名）----------
echo "\n[五格]\n";
// 单姓单名：李(7) 白(5)
$w = Kangxi::wuge([7], [5]);
check('单姓单名 天格=姓+1=8', $w['grids']['天格']['number'] === 8, (string) $w['grids']['天格']['number']);
check('单姓单名 人格=姓+名=12', $w['grids']['人格']['number'] === 12, (string) $w['grids']['人格']['number']);
check('单姓单名 地格=名+1=6', $w['grids']['地格']['number'] === 6, (string) $w['grids']['地格']['number']);
check('单姓单名 总格=姓+名=12', $w['grids']['总格']['number'] === 12, (string) $w['grids']['总格']['number']);
// 单姓双名：李(7) 梓(11) 桐(10)
$w = Kangxi::wuge([7], [11, 10]);
check('单姓双名 人格=姓+名1=18', $w['grids']['人格']['number'] === 18, (string) $w['grids']['人格']['number']);
check('单姓双名 地格=名1+名2=21', $w['grids']['地格']['number'] === 21, (string) $w['grids']['地格']['number']);
check('单姓双名 总格=姓+名1+名2=28', $w['grids']['总格']['number'] === 28, (string) $w['grids']['总格']['number']);
// 复姓双名：欧阳(15+17) 明(8) 轩(10)
$w = Kangxi::wuge([15, 17], [8, 10]);
check('复姓双名 天格=姓1+姓2=32', $w['grids']['天格']['number'] === 32, (string) $w['grids']['天格']['number']);
check('复姓双名 人格=姓2+名1=25', $w['grids']['人格']['number'] === 25, (string) $w['grids']['人格']['number']);
check('复姓双名 地格=名1+名2=18', $w['grids']['地格']['number'] === 18, (string) $w['grids']['地格']['number']);
check('复姓双名 总格=四字相加=50', $w['grids']['总格']['number'] === 50, (string) $w['grids']['总格']['number']);
check('五格含三才', !empty($w['sancai']));

// ---------- 5. 字库口径 ----------
echo "\n[字库]\n";
$chars = NameGenerator::loadChars();
check('字库非空', count($chars) > 0, count($chars) . ' 字');
$bad = [];
foreach ($chars as $c) {
    if ((int) $c['kangxi_strokes'] < (int) $c['strokes']) {
        $bad[] = $c['char'];
    }
    if (!in_array($c['wuxing'], Wuxing::ALL, true)) {
        $bad[] = $c['char'] . '(五行非法)';
    }
}
check('康熙笔画不小于简体笔画、五行取值合法', !$bad, implode('、', array_slice($bad, 0, 5)));
$sx = NameScorer::shengxiaoWuxing('龙');
check('生肖宜忌可推导（龙宜水金）', in_array('水', $sx['yi'], true), json_encode($sx, JSON_UNESCAPED_UNICODE));

// ---------- 6. 内容可信度 ----------
echo "\n[出处库]\n";
$poems = NameGenerator::loadPoems();
$mismatch = [];
foreach ($poems as $ch => $p) {
    if (mb_strpos($p['line'], $ch) === false) {
        $mismatch[] = $ch . ' 不在「' . $p['line'] . '」中';
    }
}
check('诗词条目均确实包含对应字', !$mismatch, implode('；', array_slice($mismatch, 0, 3)));

// ---------- 7. 打分与生成 ----------
echo "\n[打分与生成]\n";
$bazi = Bazi::compute('2024-05-20 10:00');
$names = NameGenerator::generate(['surname' => '李', 'sex' => 'm', 'bazi' => $bazi, 'limit' => 100]);
check('生成 100 组方案', count($names) === 100, count($names) . ' 组');
$scores = array_column($names, 'score');
$sorted = $scores;
rsort($sorted);
check('结果按总分降序', $scores === $sorted);
check('总分为 0–100 整数', min($scores) >= 0 && max($scores) <= 100, min($scores) . '–' . max($scores));
$plain = array_column($names, 'name');
check('结果无重复名', count($plain) === count(array_unique($plain)));
$keys = [];
foreach ($plain as $n) {
    $cs = preg_split('//u', $n, -1, PREG_SPLIT_NO_EMPTY);
    sort($cs);
    $keys[] = implode('', $cs);
}
check('同字异序（如「泉浩」「浩泉」）只保留一个', count($keys) === count(array_unique($keys)));
$first = [];
foreach ($plain as $n) { $f = mb_substr($n, 0, 1); $first[$f] = ($first[$f] ?? 0) + 1; }
check('结果首字有足够多样性', count($first) >= 10, count($first) . ' 种首字');

// 可复现性
$again = NameGenerator::generate(['surname' => '李', 'sex' => 'm', 'bazi' => $bazi, 'limit' => 100]);
check('同一输入结果可复现', array_column($again, 'name') === $plain);

// 性别过滤
$fNames = NameGenerator::generate(['surname' => '王', 'sex' => 'f', 'bazi' => $bazi, 'limit' => 20]);
$all = NameGenerator::loadChars();
$wrong = [];
foreach ($fNames as $n) {
    foreach ($n['chars'] as $c) {
        if (($all[$c['char']]['gender'] ?? 'u') === 'm') { $wrong[] = $c['char']; }
    }
}
check('女名不含偏男名用字', !$wrong, implode('、', $wrong));

// 单字名与辈分字
$one = NameGenerator::generate(['surname' => '李', 'sex' => 'm', 'bazi' => $bazi, 'length' => 1, 'limit' => 10]);
check('单字名生成长度为 1', $one && mb_strlen($one[0]['name']) === 1, $one ? $one[0]['name'] : '空');
$fix = NameGenerator::generate(['surname' => '李', 'sex' => 'm', 'bazi' => $bazi, 'fixed' => ['德'], 'limit' => 10]);
$allHave = true;
foreach ($fix as $n) { if (mb_strpos($n['name'], '德') === false) { $allHave = false; } }
check('辈分字固定出现在结果中', $fix && $allHave);

// 姓氏字也在字库中时不应出错（回归）
foreach (['金', '林', '江'] as $sn) {
    $r = NameGenerator::generate(['surname' => $sn, 'sex' => 'm', 'bazi' => $bazi, 'limit' => 5]);
    check("姓氏「{$sn}」生成正常", count($r) === 5, count($r) . ' 组');
}

// 非法输入
try {
    NameGenerator::generate(['surname' => 'abc', 'bazi' => $bazi]);
    check('非法姓氏抛异常', false);
} catch (InvalidArgumentException $e) {
    check('非法姓氏抛异常', true);
}

// ---------- 8. 姓名测试打分 ----------
echo "\n[姓名测试]\n";
$report = QimingController::scoreExistingName(
    ['surname' => '王', 'given_name' => '梓涵'],
    $bazi
);
check('姓名测试返回评分', isset($report['score']) && $report['score'] > 0, (string) ($report['score'] ?? 0));
check('姓名测试含六维明细', count($report['dims']) === 6, count($report['dims']) . ' 维');
check('姓名测试含五格', !empty($report['wuge']));
$missing = QimingController::scoreExistingName(['surname' => '王', 'given_name' => '龘龘'], $bazi);
check('未收录字被标记而非估算', !empty($missing['missing']), json_encode($missing['missing'], JSON_UNESCAPED_UNICODE));
check('全部未收录时标记为不可评分', $missing['scorable'] === false);
check('全部未收录时给出提示文案', $missing['summary'] !== '');
$partial = QimingController::scoreExistingName(['surname' => '王', 'given_name' => '梓龘'], $bazi);
check('部分未收录时仍可评分', $partial['scorable'] === true, 'score=' . $partial['score']);

echo "\n结果：{$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
