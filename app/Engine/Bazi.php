<?php
/**
 * 八字排盘。
 * 口径说明：
 *  - 年柱以「立春」换年（非正月初一）
 *  - 月柱以太阳黄经每 30° 换月（即十二节）
 *  - 日柱以儒略日推算，子时换日时刻可配置（默认 23:00）
 *  - 时柱由日干五鼠遁、时支按两小时一辰
 * 日主强弱为「简化模型」，仅供起名参考，不构成命理结论。
 */
final class Bazi
{
    public const GAN = ['甲', '乙', '丙', '丁', '戊', '己', '庚', '辛', '壬', '癸'];
    public const ZHI = ['子', '丑', '寅', '卯', '辰', '巳', '午', '未', '申', '酉', '戌', '亥'];
    public const GAN_WUXING = ['甲' => '木', '乙' => '木', '丙' => '火', '丁' => '火', '戊' => '土',
                               '己' => '土', '庚' => '金', '辛' => '金', '壬' => '水', '癸' => '水'];
    /** 地支本气五行 */
    public const ZHI_WUXING = ['子' => '水', '丑' => '土', '寅' => '木', '卯' => '木', '辰' => '土', '巳' => '火',
                               '午' => '火', '未' => '土', '申' => '金', '酉' => '金', '戌' => '土', '亥' => '水'];
    /** 地支藏干 */
    public const ZHI_CANGGAN = [
        '子' => ['癸'], '丑' => ['己', '癸', '辛'], '寅' => ['甲', '丙', '戊'], '卯' => ['乙'],
        '辰' => ['戊', '乙', '癸'], '巳' => ['丙', '戊', '庚'], '午' => ['丁', '己'], '未' => ['己', '丁', '乙'],
        '申' => ['庚', '壬', '戊'], '酉' => ['辛'], '戌' => ['戊', '辛', '丁'], '亥' => ['壬', '甲'],
    ];
    public const SHENGXIAO = ['鼠', '牛', '虎', '兔', '龙', '蛇', '马', '羊', '猴', '鸡', '狗', '猪'];
    public const SHICHEN = ['子时', '丑时', '寅时', '卯时', '辰时', '巳时', '午时', '未时', '申时', '酉时', '戌时', '亥时'];

    /**
     * @param string $datetime 'Y-m-d H:i'（本地时区）
     * @return array<string,mixed>
     */
    public static function compute(string $datetime): array
    {
        $ts = strtotime($datetime);
        if ($ts === false) {
            throw new InvalidArgumentException('出生时间格式不正确');
        }
        $boundary = (int) Config::get('app.day_boundary_hour', 23);
        $hour = (int) date('G', $ts);

        // 年柱：以立春为界
        $gregYear = (int) date('Y', $ts);
        $lichun   = SolarTerm::lichunTs($gregYear);
        $solarYear = $ts < $lichun ? $gregYear - 1 : $gregYear;
        $yearIdx   = self::cycleIndex($solarYear);
        $yearGan   = $yearIdx % 10;
        $yearZhi   = $yearIdx % 12;

        // 月柱：由太阳黄经判定月支，月干用五虎遁
        $sunLon = SolarTerm::sunLongitude(SolarTerm::jd((float) $ts));
        $monthZhi = SolarTerm::monthZhiIndex($sunLon);
        $monthGan = (($yearGan % 5) * 2 + 2 + (($monthZhi - 2 + 12) % 12)) % 10;

        // 日柱：儒略日推算；子时换日
        $dayTs = $ts;
        if ($hour >= $boundary) {
            $dayTs = (int) strtotime(date('Y-m-d', $ts) . ' +1 day');
        }
        [$dy, $dm, $dd] = array_map('intval', explode('-', date('Y-m-d', $dayTs)));
        $jdn = self::julianDay($dy, $dm, $dd);
        $dayIdx = ($jdn + 49) % 60;
        $dayGan = $dayIdx % 10;
        $dayZhi = $dayIdx % 12;

        // 时柱：五鼠遁
        $hourZhi = (int) intdiv(($hour + 1) % 24, 2);
        $hourGan = ((($dayGan % 5) * 2) + $hourZhi) % 10;

        $pillars = [
            'year'  => ['gan' => self::GAN[$yearGan],  'zhi' => self::ZHI[$yearZhi],  'gan_i' => $yearGan,  'zhi_i' => $yearZhi],
            'month' => ['gan' => self::GAN[$monthGan], 'zhi' => self::ZHI[$monthZhi], 'gan_i' => $monthGan, 'zhi_i' => $monthZhi],
            'day'   => ['gan' => self::GAN[$dayGan],   'zhi' => self::ZHI[$dayZhi],   'gan_i' => $dayGan,   'zhi_i' => $dayZhi],
            'hour'  => ['gan' => self::GAN[$hourGan],  'zhi' => self::ZHI[$hourZhi],  'gan_i' => $hourGan,  'zhi_i' => $hourZhi],
        ];

        $ganList = [$pillars['year']['gan'], $pillars['month']['gan'], $pillars['day']['gan'], $pillars['hour']['gan']];
        $zhiList = [$pillars['year']['zhi'], $pillars['month']['zhi'], $pillars['day']['zhi'], $pillars['hour']['zhi']];

        $ganzhiList = [];
        foreach ($ganList as $g) {
            $ganzhiList[] = self::GAN_WUXING[$g];
        }
        foreach ($zhiList as $z) {
            $ganzhiList[] = self::ZHI_WUXING[$z];
        }
        $countGanzhi = Wuxing::count($ganzhiList);

        $cangganList = $ganzhiList;
        foreach ($zhiList as $z) {
            foreach (self::ZHI_CANGGAN[$z] as $cg) {
                $cangganList[] = self::GAN_WUXING[$cg];
            }
        }
        $countCanggan = Wuxing::count($cangganList);

        $mode = Config::get('app.wuxing_mode', 'ganzhi');
        $counts = $mode === 'canggan' ? $countCanggan : $countGanzhi;

        $dayMaster = $pillars['day']['gan'];
        $dayWx = self::GAN_WUXING[$dayMaster];
        $strength = self::analyseStrength($dayWx, $monthZhi, $countCanggan);

        return [
            'solar'        => date('Y-m-d H:i', $ts),
            'solar_year'   => $solarYear,
            'lichun'       => date('Y-m-d H:i', (int) $lichun),
            'pillars'      => $pillars,
            'bazi'         => implode(' ', array_map(static fn($p) => $p['gan'] . $p['zhi'], $pillars)),
            'gan_list'     => $ganList,
            'zhi_list'     => $zhiList,
            'shengxiao'    => self::SHENGXIAO[$yearZhi],
            'shichen'      => self::SHICHEN[$hourZhi],
            'wuxing'       => $counts,
            'wuxing_ganzhi'=> $countGanzhi,
            'wuxing_canggan' => $countCanggan,
            'wuxing_mode'  => $mode,
            'missing'      => Wuxing::missing($counts),
            'day_master'   => $dayMaster,
            'day_master_wx'=> $dayWx,
            'strength'     => $strength,
            'sun_longitude'=> round($sunLon, 3),
        ];
    }

    /** 年干支序号（甲子=0） */
    public static function cycleIndex(int $year): int
    {
        return (($year - 4) % 60 + 60) % 60;
    }

    /** 公历日期的儒略日数（正午） */
    public static function julianDay(int $y, int $m, int $d): int
    {
        $a  = intdiv(14 - $m, 12);
        $yy = $y + 4800 - $a;
        $mm = $m + 12 * $a - 3;
        return $d + intdiv(153 * $mm + 2, 5) + 365 * $yy + intdiv($yy, 4)
            - intdiv($yy, 100) + intdiv($yy, 400) - 32045;
    }

    /**
     * 日主强弱（简化模型）：
     * 同类 = 比劫(同我) + 印星(生我)；异类 = 食伤(我生) + 财星(我克) + 官杀(克我)
     * 再叠加月令权重。结果为「偏强 / 偏弱 / 均衡」。
     */
    public static function analyseStrength(string $dayWx, int $monthZhi, array $countCanggan): array
    {
        $same = 0;
        $other = 0;
        foreach ($countCanggan as $wx => $n) {
            $rel = Wuxing::tenGod($dayWx, $wx);
            if ($rel === '比劫' || $rel === '印星') {
                $same += $n;
            } else {
                $other += $n;
            }
        }
        $monthWx = self::ZHI_WUXING[self::ZHI[$monthZhi]];
        $monthRel = Wuxing::tenGod($dayWx, $monthWx);
        $monthBonus = ($monthRel === '比劫' || $monthRel === '印星') ? 2 : -2;

        $sameScore = $same + max(0, $monthBonus);
        $otherScore = $other + max(0, -$monthBonus);
        $total = max(1, $sameScore + $otherScore);
        $ratio = $sameScore / $total;

        if ($ratio >= 0.62) {
            $level = '偏强';
        } elseif ($ratio <= 0.38) {
            $level = '偏弱';
        } else {
            $level = '均衡';
        }

        if ($level === '偏弱') {
            $xiyong = [Wuxing::shengMe($dayWx), $dayWx];
        } elseif ($level === '偏强') {
            $xiyong = [Wuxing::iKe($dayWx), Wuxing::iSheng($dayWx)];
        } else {
            $xiyong = [$dayWx, Wuxing::iSheng($dayWx)];
        }
        $xiyong = array_values(array_unique($xiyong));
        $ji = array_values(array_diff(Wuxing::ALL, $xiyong));

        return [
            'level'      => $level,
            'ratio'      => round($ratio, 3),
            'same'       => $same,
            'other'      => $other,
            'month_wx'   => $monthWx,
            'xiyong'     => $xiyong,
            'jishen'     => $ji,
            'note'       => '简化模型：按十神同类/异类配比与月令加权估算，仅作起名参考。',
        ];
    }
}
