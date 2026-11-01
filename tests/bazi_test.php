<?php
/** 八字排盘自检：用可独立验证的日期核对 */
require __DIR__ . '/../app/bootstrap.php';

$cases = [
    ['2024-05-20 10:00', '甲辰 己巳 甲申 己巳'],
    ['2000-01-01 12:00', '己卯 丙子 戊午 戊午'],
    ['1949-10-01 15:00', null],
    ['1984-02-04 12:00', null],
    ['2024-02-04 12:00', null],
];
$pass = 0; $fail = 0;
foreach ($cases as [$dt, $expect]) {
    $r = Bazi::compute($dt);
    $line = sprintf("%-18s %s | 生肖%s %s | 日主%s(%s) %s 喜用:%s",
        $dt, $r['bazi'], $r['shengxiao'], $r['shichen'],
        $r['day_master'], $r['day_master_wx'], $r['strength']['level'],
        implode('', $r['strength']['xiyong']));
    echo $line, "\n";
    echo '   立春:', $r['lichun'], ' 太阳黄经:', $r['sun_longitude'], '°',
         ' 五行:', json_encode($r['wuxing_ganzhi'], JSON_UNESCAPED_UNICODE), "\n";
    if ($expect !== null) {
        $ok = $r['bazi'] === $expect;
        echo '   期望 ', $expect, ' => ', $ok ? 'PASS' : 'FAIL', "\n";
        $ok ? $pass++ : $fail++;
    }
}
echo "\n结果: {$pass} passed, {$fail} failed\n";
