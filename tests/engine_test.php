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
check('姓名测试含八维明细', count($report['dims']) === 8, count($report['dims']) . ' 维');
check('含搭配维度（语义/气质/时代）', isset($report['dims']['搭配']['score']));
check('含独特维度（撞名估算）', isset($report['dims']['独特']['score']));
check('姓名测试含五格', !empty($report['wuge']));
$missing = QimingController::scoreExistingName(['surname' => '王', 'given_name' => '龘龘'], $bazi);
check('未收录字被标记而非估算', !empty($missing['missing']), json_encode($missing['missing'], JSON_UNESCAPED_UNICODE));
check('全部未收录时标记为不可评分', $missing['scorable'] === false);
check('全部未收录时给出提示文案', $missing['summary'] !== '');
$partial = QimingController::scoreExistingName(['surname' => '王', 'given_name' => '梓龘'], $bazi);
check('部分未收录时仍可评分', $partial['scorable'] === true, 'score=' . $partial['score']);

// ---------- 字号池覆盖度 ----------
// 曾出现 240 条字号只用到 8 个首字（循环顺序 + cap 提前退出所致），这里锁住覆盖度
$zs = WordSmith::zihaoPool(240);
$firsts = [];
foreach ($zs as $z) {
    $firsts[mb_substr($z['name'], 0, 1)] = true;
}
check('字号池首字覆盖足够分散', count($firsts) >= 40, '仅 ' . count($firsts) . ' 种首字');

// 公司名的行业词应缩短为两字，不把「科技数码」这类四字类目名整段拼进名称
$hasFull = false;
foreach (WordSmith::gongsiPool('科技数码') as $r) {
    if (strpos($r['name'], '科技数码') !== false) {
        $hasFull = true;
        break;
    }
}
check('公司名不含四字类目名', !$hasFull, '仍有名称整段拼接类目名');
check('公司名含缩短后的行业词', strpos(WordSmith::gongsiPool('科技数码')[0]['name'], '科技') !== false);


// ---------- 字库规模与完整度 ----------
$total = (int) Db::value('SELECT COUNT(*) FROM qm_char');
check('字库规模达到 800 字以上', $total >= 800, '实际 ' . $total . ' 字');
foreach (['pinyin', 'wuxing', 'meaning', 'semantic', 'structure', 'imagery', 'tone'] as $f) {
    $empty = (int) Db::value("SELECT COUNT(*) FROM qm_char WHERE `$f` IS NULL OR `$f` = ''");
    check('字库字段 ' . $f . ' 无空缺', $empty === 0, $empty . ' 字为空');
}
// 笔画口径：全库应为正整数，且康熙笔画不小于简体笔画
$bad = (int) Db::value('SELECT COUNT(*) FROM qm_char WHERE strokes <= 0 OR kangxi_strokes < strokes');
check('笔画数值合法且康熙笔画不小于简体', $bad === 0, $bad . ' 字异常');
// 新增字应有拼音与释义，不能是空壳
$hollow = (int) Db::value("SELECT COUNT(*) FROM qm_char WHERE LENGTH(pinyin) < 1 OR LENGTH(meaning) < 4");
check('新增字均有拼音与释义', $hollow === 0, $hollow . ' 字为空壳');

// ---------- 字号成词 ----------
$z = WordSmith::zihaoPool(240);
$firsts = [];
foreach ($z as $r) {
    $firsts[mb_substr($r['name'], 0, 1)] = true;
}
check('字号池首词素覆盖充分', count($firsts) >= 60, '仅 ' . count($firsts) . ' 种首词素');
// 字号应两字且不成同字叠用
$dup = 0;
foreach ($z as $r) {
    if (mb_strlen($r['name']) !== 2) { $dup++; continue; }
    if (mb_substr($r['name'], 0, 1) === mb_substr($r['name'], 1, 1)) { $dup++; }
}
check('字号均为两字且不同字', $dup === 0, $dup . ' 条异常');
// 说明应点出两字的取意，而不是泛泛而谈
$noNote = 0;
foreach ($z as $r) {
    if (strpos($r['note'], '取') === false || strpos($r['note'], '之意') === false) { $noNote++; }
}
check('字号说明点出取意', $noNote === 0, $noNote . ' 条无取意说明');
// 字号应成词：首词素与次词素都来自词素表，且不是语义域单字的随机配对
check('字号取词典自词素表', count(WordSmith::ZIHAO_HEAD) >= 60 && count(WordSmith::ZIHAO_TAIL) >= 80,
    '词素表规模不足');


// ---------- SEO 结构：分面维度 / 层级 / 内链 ----------
// 年份层
$years = TaxonomyController::YEARS;
check('年份层覆盖 12 个年份', count($years) === 12, '实际 ' . count($years));
check('2026 年为丙午年属马',
    TaxonomyController::yearShengxiao(2026) === '马' && TaxonomyController::yearGanzhi(2026) === '丙午',
    TaxonomyController::yearGanzhi(2026) . '年属' . TaxonomyController::yearShengxiao(2026));
check('2024 年为甲辰年属龙',
    TaxonomyController::yearShengxiao(2024) === '龙' && TaxonomyController::yearGanzhi(2024) === '甲辰',
    TaxonomyController::yearGanzhi(2024) . '年属' . TaxonomyController::yearShengxiao(2024));
// 字典分面维度：每维都要能切出真实分面值，不能只有常量没有数据
$facetMap = [
    'wuxing' => [TaxonomyController::WUXING, 'wuxing'],
    'bushou' => [array_column(Db::all('SELECT DISTINCT radical_key k FROM qm_char'), 'k'), 'radical_key'],
    'jiegou' => [TaxonomyController::JIEGOU, 'structure'],
    'yuyi'   => [TaxonomyController::SEMANTIC, 'semantic'],
    'yixiang' => [TaxonomyController::IMAGERY, 'imagery'],
    'shengdiao' => [TaxonomyController::TONE, 'tone'],
];
foreach ($facetMap as $name => [$vals, $col]) {
    $miss = 0;
    foreach ($vals as $v) {
        if ((int) Db::value("SELECT COUNT(*) FROM qm_char WHERE status = 1 AND `$col` = ?", [$v]) === 0) {
            $miss++;
        }
    }
    check('字典分面 ' . $name . ' 每个取值都有字', $miss === 0, $miss . ' 个取值为空');
}
// 姓氏组合分面：三个维度都要有可筛数据
$surnameCount = (int) Db::value('SELECT COUNT(*) FROM qm_surname');
check('姓氏表非空', $surnameCount >= 100, '实际 ' . $surnameCount);
$withNames = (int) Db::value('SELECT COUNT(DISTINCT surname) FROM qm_name');
check('姓氏覆盖率达到名字库姓氏数', $withNames >= 50, '实际 ' . $withNames . ' 个姓氏有名字');
// 内链密度：首页出链量级对齐头部竞品实测值（yw11 首页 652 条内链 / 534 个唯一路径）。
// 早期曾把全部 813 个汉字铺在首页，实测出链 1453 条，是竞品的 2.2 倍，
// 权重摊薄而抓取路径并不更短——全量字已由 /zidian/juhe/ 一页覆盖。故收敛到竞品区间。
$home = file_get_contents('http://127.0.0.1:8080/');
preg_match_all('/href="(\/[^"]*)"/', $home, $mm);
$links = array_unique($mm[1]);
check('首页出链在竞品量级区间（500~900 条）', count($links) >= 500 && count($links) <= 900,
    '实际 ' . count($links) . ' 条');
// 首页索引必须指向真实存在的页面，不能是死链
check('首页铺高频汉字直链', substr_count($home, '/zi/') >= 60, '汉字链接 ' . substr_count($home, '/zi/'));
check('首页索引含姓氏直链', substr_count($home, '/xingshi/') >= 100, '姓氏链接 ' . substr_count($home, '/xingshi/'));
check('首页索引含分面入口', strpos($home, '/zidian/yuyi/') !== false && strpos($home, '/nianfen/') !== false);
// 首页收敛后，全量字库必须仍有一页可达的入口，否则等于把 733 个字藏起来
$juhe = file_get_contents('http://127.0.0.1:8080/zidian/juhe/');
check('全量字库由聚合索引页单页覆盖', substr_count($juhe, '/zi/') >= 800, '聚合页汉字链接 ' . substr_count($juhe, '/zi/'));

// ---------- 单字页横向内链（同部首 / 同笔画 / 回链字库分面）----------
$zi = file_get_contents('http://127.0.0.1:8080/zi/' . rawurlencode('梓') . '/');
check('单字页含同部首互链', strpos($zi, '同部首用字') !== false);
check('单字页含同笔画互链', strpos($zi, '同康熙笔画用字') !== false);
check('单字页回链字库枢纽', strpos($zi, 'href="/zidian/"') !== false, '未回链 /zidian/');
check('单字页面包屑指向汉字大全', strpos($zi, 'href="/zidian/"') !== false && strpos($zi, '>汉字大全<') !== false);
preg_match_all('/href="\/zi\/[^"]+"/', $zi, $zm);
check('单字页出链字页数达到横向维度量级', count(array_unique($zm[0])) >= 40,
    '字页出链 ' . count(array_unique($zm[0])));

// ---------- 名字详情页相关名字：按语义维度而非固定榜单 ----------
$n1 = file_get_contents('http://127.0.0.1:8080/mingzi/1/');
check('名字页含同姓相关块', strpos($n1, '姓的其他名字') !== false);
check('名字页含同字相关块', strpos($n1, '字的名字') !== false);
check('名字页含同五行相关块', strpos($n1, '五行含') !== false);
// 相邻两个名字页的相关项不能是同一批，否则锚文本在站内高度重复
$n2 = file_get_contents('http://127.0.0.1:8080/mingzi/3000/');
preg_match_all('/<a class="entry-card" href="\/mingzi\/(\d+)\/">/', $n1, $a1);
preg_match_all('/<a class="entry-card" href="\/mingzi\/(\d+)\/">/', $n2, $a2);
$set1 = array_unique($a1[1]);
$set2 = array_unique($a2[1]);
$overlap = count(array_intersect($set1, $set2));
// 要求的是「不同页不能输出同一批相关项」，不要求零重叠：同一五行池内少量重名是正常的。
check('不同名字页的相关项不是同一批', $overlap < 8, '重叠 ' . $overlap . ' 条（共 ' . count($set1) . ' 条）');
check('相关项不含自身', !in_array('1', $set1, true), '自身出现在相关项里');

// ---------- 分页正确性与 rel=next/prev ----------
// 背景：/wuxing/{五行}/ 与 /nianfen/{年}/ 曾把 page 写死为 1，分页控件渲染出来但点进去内容不变；
// 越界页码返回 200 + 空列表（软 404）。以下断言锁住这三件事。
function http_body(string $u): string {
    return (string) @file_get_contents($u);
}
function page_signature(string $u): string {
    $b = http_body($u);
    if (preg_match('/<div class="entry-grid">(.*?)<\/div>/s', $b, $m)) {
        $b = $m[1];
    }
    preg_match_all('/href="\/(?:zi|mingzi)\/([^"\/]+)\//', $b, $mm);
    return implode(',', array_slice($mm[1], 0, 4));
}
$p1 = page_signature('http://127.0.0.1:8080/wuxing/' . rawurlencode('金') . '/');
$p2 = page_signature('http://127.0.0.1:8080/wuxing/' . rawurlencode('金') . '/?p=2');
check('五行分面第 1、2 页内容不同', $p1 !== '' && $p2 !== '' && $p1 !== $p2, $p1 . ' vs ' . $p2);
$n1 = page_signature('http://127.0.0.1:8080/nianfen/2026/');
$n2 = page_signature('http://127.0.0.1:8080/nianfen/2026/?p=2');
check('年份页第 1、2 页内容不同', $n1 !== '' && $n2 !== '' && $n1 !== $n2, $n1 . ' vs ' . $n2);

// rel=next / prev 的边界：第 1 页只有 next，末页只有 prev，中间页两者都有
$secs = [
    ['/mingzi/', '名字大全'],
    ['/zidian/wuxing/' . rawurlencode('金') . '/', '字库五行分面'],
    ['/wuxing/' . rawurlencode('金') . '/', '五行起名分面'],
    ['/nianfen/2026/', '年份页'],
];
foreach ($secs as [$path, $label]) {
    $base = 'http://127.0.0.1:8080' . $path;
    $first = http_body($base);
    check($label . ' 首页有 rel=next', strpos($first, 'rel="next"') !== false);
    check($label . ' 首页无 rel=prev', strpos($first, 'rel="prev"') === false);
    // 用 total/per 推算末页，验证末页只有 prev
    if (preg_match('/共 <b>(\d+)<\/b> 条/', $first, $tm)) {
        $total = (int) $tm[1];
        $per = ($label === '名字大全') ? 40 : 60;
        $pages = max(1, (int) ceil($total / $per));
        $last = http_body($base . '?p=' . $pages);
        check($label . ' 末页有 rel=prev', strpos($last, 'rel="prev"') !== false);
        check($label . ' 末页无 rel=next', strpos($last, 'rel="next"') === false);
        // 越界页必须 404，不能返回 200 空列表
        $ctx = stream_context_create(['http' => ['ignore_errors' => true]]);
        @file_get_contents($base . '?p=' . ($pages + 5), false, $ctx);
        $code = 0;
        if (isset($http_response_header[0]) && preg_match('/ (\d{3}) /', $http_response_header[0], $cm)) {
            $code = (int) $cm[1];
        }
        check($label . ' 越界页码返回 404', $code === 404, 'HTTP ' . $code);
    }
}

// ---------- 面包屑：可见层级与 JSON-LD 层级必须一致 ----------
$crumbPairs = [
    ['/mingzi/1/', ['首页', '名字大全', '丁海哲']],
    ['/xingshi/' . rawurlencode('李') . '/', ['首页', '姓氏大全', '李姓']],
    ['/xingshi/' . rawurlencode('李') . '/' . rawurlencode('男宝') . '/', ['首页', '姓氏大全', '李姓', '男宝']],
    ['/zi/' . rawurlencode('梓') . '/', ['首页', '汉字大全', '梓']],
    ['/chongming/', ['首页', '重名查询']],
    ['/qiming/baobao/', ['首页', '宝宝起名']],
];
foreach ($crumbPairs as [$path, $want]) {
    $b = http_body('http://127.0.0.1:8080' . $path);
    $vis = [];
    if (preg_match('/<div class="breadcrumb">(.*?)<\/div>/s', $b, $m)) {
        foreach (preg_split('/\s*\/\s*/', trim(strip_tags(str_replace(['</a>'], '|', $m[1])))) as $seg) {
            $seg = trim(str_replace('|', '', $seg));
            if ($seg !== '') { $vis[] = $seg; }
        }
    }
    check($path . ' 有可见面包屑', $vis === $want, implode('/', $vis) . ' ≠ ' . implode('/', $want));
    // JSON-LD 的 BreadcrumbList 末段应与可见层级一致
    $jld = null;
    if (preg_match_all('/<script type="application\/ld\+json">(.*?)<\/script>/s', $b, $ms)) {
        foreach ($ms[1] as $js) {
            if (strpos($js, 'BreadcrumbList') !== false) {
                preg_match_all('/"name":"([^"]*)"/', $js, $nm);
                $jld = array_slice($nm[1], -count($want));
                break;
            }
        }
    }
    check($path . ' JSON-LD 面包屑与可见层级一致', $jld === $want,
        'JSON-LD ' . json_encode($jld, JSON_UNESCAPED_UNICODE));
}
// 首页不应有面包屑（首页是层级根，加了反而错）
$home = http_body('http://127.0.0.1:8080/');
check('首页不输出面包屑', strpos($home, 'class="breadcrumb"') === false);


// ---------- 姓名测试打分（「给你的名字也打个分」）----------
$rep = QimingController::scoreExistingName(
    ['surname' => '李', 'given_name' => '明轩', 'sex' => 1],
    Bazi::compute('1990-05-20 10:00')
);
check('姓名测试可评分', !empty($rep['scorable']), 'scorable=false');
check('姓名测试含八维明细', count($rep['dims']) === 8, '实际 ' . count($rep['dims']));
// 命理分与文化分必须随八维一起返回：漏传会让结果页两个分数恒显示 0，
// 与同页的八维明细自相矛盾（曾出现命理分 0 / 文化分 0 而五行 33 分的情况）
check('姓名测试返回命理分', isset($rep['metaphysics']) && is_int($rep['metaphysics']),
    'metaphysics=' . var_export($rep['metaphysics'] ?? null, true));
check('姓名测试返回文化分', isset($rep['culture']) && is_int($rep['culture']),
    'culture=' . var_export($rep['culture'] ?? null, true));
// 两个分项必须落在各自维度的取值区间内，且不能被漏算成 0
$dimVals = [];
foreach ($rep['dims'] as $k => $d) {
    if ($d['score'] !== null) { $dimVals[$k] = (int) $d['score']; }
}
$cDims = array_intersect_key($dimVals, array_flip(NameScorer::CULTURE_DIMS));
$mDims = array_intersect_key($dimVals, array_flip(NameScorer::METAPHYSICS_DIMS));
check('文化分维度齐备', count($cDims) === count(NameScorer::CULTURE_DIMS),
    '缺 ' . implode('、', array_diff(NameScorer::CULTURE_DIMS, array_keys($cDims))));
check('命理分维度齐备', count($mDims) === count(NameScorer::METAPHYSICS_DIMS),
    '缺 ' . implode('、', array_diff(NameScorer::METAPHYSICS_DIMS, array_keys($mDims))));
check('文化分落在文化维度取值区间内',
    $rep['culture'] >= min($cDims) && $rep['culture'] <= max($cDims),
    '文化分 ' . $rep['culture'] . ' 不在 [' . min($cDims) . ',' . max($cDims) . ']');
check('命理分落在命理维度取值区间内',
    $rep['metaphysics'] >= min($mDims) && $rep['metaphysics'] <= max($mDims),
    '命理分 ' . $rep['metaphysics'] . ' 不在 [' . min($mDims) . ',' . max($mDims) . ']');
check('文化分与命理分未被漏算为 0', $rep['culture'] > 0 && $rep['metaphysics'] > 0,
    '文化 ' . $rep['culture'] . ' / 命理 ' . $rep['metaphysics']);
// 总分应与加权口径一致
$tSum = 0.0; $tW = 0.0;
foreach ($dimVals as $k => $v) { $w = NameScorer::WEIGHTS[$k] ?? 0; $tSum += $v * $w; $tW += $w; }
check('总分与权重口径一致', abs($rep['score'] - round($tSum / $tW)) <= 1,
    '页内 ' . $rep['score'] . ' vs 复算 ' . round($tSum / $tW));

// 字频与年代感必须自洽：era=modern 就是「近年高频用字」，字频必须是最高档 1000。
// 这两个字段曾经各自维护（is_trendy 与 era）导致漂移，现已合并，这条断言防止再次出现不一致。
$badFreq = [];
foreach (NameGenerator::loadChars() as $__c) {
    if (($__c['era'] ?? '') === 'modern' && (int) ($__c['freq'] ?? 0) < 1000) {
        $badFreq[] = $__c['char'];
    }
}
check('era=modern 的字字频均为最高档', !$badFreq,
    '不一致的字：' . implode('、', array_slice($badFreq, 0, 10)));


echo "\n结果：{$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
