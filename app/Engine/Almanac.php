<?php
/**
 * 今日黄历信息。
 *
 * 口径说明：
 *  - 农历日期由 Lunar 换算；
 *  - 干支、生肖复用 Bazi 排盘引擎，保证与起名结果同一套算法；
 *  - 冲煞、建除十二神、吉时、喜神方位均按传统通行的推算法则计算，属民俗文化参考。
 */
final class Almanac
{
    /** 六冲：子午、丑未、寅申、卯酉、辰戌、巳亥 */
    private const CHONG = [6, 7, 8, 9, 10, 11, 0, 1, 2, 3, 4, 5];

    /** 六合：子丑、寅亥、卯戌、辰酉、巳申、午未 */
    private const LIUHE = [1, 0, 11, 10, 9, 8, 7, 6, 5, 4, 3, 2];

    /** 三合局：申子辰、亥卯未、寅午戌、巳酉丑 */
    private const SANHE = [
        [8, 0, 4], [11, 3, 7], [2, 6, 10], [5, 9, 1],
    ];

    /** 建除十二神 */
    private const JIANCHU = ['建', '除', '满', '平', '定', '执', '破', '危', '成', '收', '开', '闭'];

    /** 建除十二神的传统含义（通行说法） */
    private const JIANCHU_DESC = [
        '建' => '万物生育、健壮之日',
        '除' => '除旧布新、扫除不祥',
        '满' => '丰收圆满、福德之日',
        '平' => '平常安稳、无大起伏',
        '定' => '安定守成、诸事可定',
        '执' => '操持执守、宜守不宜进',
        '破' => '破败冲损、宜破不宜立',
        '危' => '危险不稳、宜谨慎行事',
        '成' => '成就结果、诸事可成',
        '收' => '收获收纳、宜收不宜散',
        '开' => '开通顺遂、百事可开',
        '闭' => '闭藏收敛、宜藏不宜露',
    ];

    /** 喜神方位：甲己艮、乙庚乾、丙辛坤、丁壬离、戊癸巽 */
    private const XIXI = ['艮（东北）', '乾（西北）', '坤（西南）', '离（正南）', '巽（东南）'];

    /** 二十四节气（按太阳黄经 315° 起算，每 15° 一个） */
    private const TERMS = [
        '立春', '雨水', '惊蛰', '春分', '清明', '谷雨',
        '立夏', '小满', '芒种', '夏至', '小暑', '大暑',
        '立秋', '处暑', '白露', '秋分', '寒露', '霜降',
        '立冬', '小雪', '大雪', '冬至', '小寒', '大寒',
    ];

    /** 十二时辰的时段标签 */
    private const SHICHEN_LABEL = [
        '子时 23:00–00:59', '丑时 01:00–02:59', '寅时 03:00–04:59', '卯时 05:00–06:59',
        '辰时 07:00–08:59', '巳时 09:00–10:59', '午时 11:00–12:59', '未时 13:00–14:59',
        '申时 15:00–16:59', '酉时 17:00–18:59', '戌时 19:00–20:59', '亥时 21:00–22:59',
    ];

    /**
     * 计算某一天的黄历信息。
     * @param string $date 形如 2026-10-28
     */
    public static function day(string $date): array
    {
        $ts = strtotime($date . ' 12:00');
        $y = (int) date('Y', $ts);
        $m = (int) date('n', $ts);
        $d = (int) date('j', $ts);

        $bazi = Bazi::compute(date('Y-m-d', $ts) . ' 12:00');
        $lunar = Lunar::fromSolar($y, $m, $d);

        $dayGanI = (int) $bazi['pillars']['day']['gan_i'];
        $dayZhiI = (int) $bazi['pillars']['day']['zhi_i'];
        $monthZhiI = (int) $bazi['pillars']['month']['zhi_i'];

        // 冲煞：日支所冲之支对应的生肖
        $chongZhiI = self::CHONG[$dayZhiI];
        $chongText = '冲' . Lunar::SHENGXIAO[$chongZhiI] . '（' . Lunar::ZHI[$chongZhiI] . '）';

        // 建除十二神：以月建为「建」，顺推
        $jcI = ($dayZhiI - $monthZhiI + 12) % 12;
        $jianchu = self::JIANCHU[$jcI];

        // 吉时：与日支六合、三合的三个支
        $good = [self::LIUHE[$dayZhiI]];
        foreach (self::SANHE as $group) {
            if (in_array($dayZhiI, $group, true)) {
                foreach ($group as $z) {
                    if ($z !== $dayZhiI) {
                        $good[] = $z;
                    }
                }
                break;
            }
        }
        $good = array_values(array_unique($good));
        sort($good);
        $goodHours = [];
        foreach ($good as $z) {
            $goodHours[] = ['zhi' => Lunar::ZHI[$z], 'label' => self::SHICHEN_LABEL[$z]];
        }

        // 喜神方位
        $xixi = self::XIXI[$dayGanI % 5];

        // 当前节气与下一节气（按太阳黄经每 15° 划分）
        // 太阳黄经每 15° 一个节气，以立春 315° 为起点；用 fmod 避免浮点取模的隐式转整
        $lon = (float) ($bazi['sun_longitude'] ?? 0);
        $rel = fmod($lon - 315 + 720, 360);
        $idx = (int) floor($rel / 15);
        $termNow = self::TERMS[$idx % 24];
        $termNext = self::TERMS[($idx + 1) % 24];

        return [
            'date'        => date('Y年n月j日', $ts),
            'week'        => '星期' . ['日', '一', '二', '三', '四', '五', '六'][(int) date('w', $ts)],
            'solar_day'   => $d,
            'solar_month' => $m,
            'lunar'       => $lunar,
            'ganzhi'      => $bazi['bazi'],
            'day_ganzhi'  => $bazi['pillars']['day']['gan'] . $bazi['pillars']['day']['zhi'],
            'shengxiao'   => $bazi['shengxiao'],
            'day_master'  => $bazi['day_master'],
            'day_master_wx' => $bazi['day_master_wx'],
            'chong'       => $chongText,
            'jianchu'     => $jianchu,
            'jianchu_desc'=> self::JIANCHU_DESC[$jianchu] ?? '',
            'good_hours'  => $goodHours,
            'xixi'        => $xixi,
            'term_now'    => $termNow,
            'term_next'   => $termNext,
            'wuxing'      => $bazi['wuxing'],
        ];
    }
}
