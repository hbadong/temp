<?php
/**
 * 农历转换（1900–2100）。
 *
 * 数据表编码（每个年份一个 17 位整数）：
 *   bit 0–3      闰月月份，0 表示当年无闰月
 *   bit 4–15     正月到十二月的月大小，1 = 30 天（大月），0 = 29 天（小月）
 *   bit 16       闰月天数，1 = 30 天，0 = 29 天
 *
 * 算法口径：以 1900 年 1 月 31 日（农历庚子年正月初一）为基准日累加。
 */
final class Lunar
{
    private const LUNAR_INFO = [
        0x04bd8, 0x04ae0, 0x0a570, 0x054d5, 0x0d260, 0x0d950, 0x16554, 0x056a0, 0x09ad0, 0x055d2, // 1900-1909
        0x04ae0, 0x0a5b6, 0x0a4d0, 0x0d250, 0x1d255, 0x0b540, 0x0d6a0, 0x0ada2, 0x095b0, 0x14977, // 1910-1919
        0x04970, 0x0a4b0, 0x0b4b5, 0x06a50, 0x06d40, 0x1ab54, 0x02b60, 0x09570, 0x052f2, 0x04970, // 1920-1929
        0x06566, 0x0d4a0, 0x0ea50, 0x06e95, 0x05ad0, 0x02b60, 0x186e3, 0x092e0, 0x1c8d7, 0x0c950, // 1930-1939
        0x0d4a0, 0x1d8a6, 0x0b550, 0x056a0, 0x1a5b4, 0x025d0, 0x092d0, 0x0d2b2, 0x0a950, 0x0b557, // 1940-1949
        0x06ca0, 0x0b550, 0x15355, 0x04da0, 0x0a5b0, 0x14573, 0x052b0, 0x0a9a8, 0x0e950, 0x06aa0, // 1950-1959
        0x0aea6, 0x0ab50, 0x04b60, 0x0aae4, 0x0a570, 0x05260, 0x0f263, 0x0d950, 0x05b57, 0x056a0, // 1960-1969
        0x096d0, 0x04dd5, 0x04ad0, 0x0a4d0, 0x0d4d4, 0x0d250, 0x0d558, 0x0b540, 0x0b6a0, 0x195a6, // 1970-1979
        0x095b0, 0x049b0, 0x0a974, 0x0a4b0, 0x0b27a, 0x06a50, 0x06d40, 0x0af46, 0x0ab60, 0x09570, // 1980-1989
        0x04af5, 0x04970, 0x064b0, 0x074a3, 0x0ea50, 0x06b58, 0x055c0, 0x0ab60, 0x096d5, 0x092e0, // 1990-1999
        0x0c960, 0x0d954, 0x0d4a0, 0x0da50, 0x07552, 0x056a0, 0x0abb7, 0x025d0, 0x092d0, 0x0cab5, // 2000-2009
        0x0a950, 0x0b4a0, 0x0baa4, 0x0ad50, 0x055d9, 0x04ba0, 0x0a5b0, 0x15176, 0x052b0, 0x0a930, // 2010-2019
        0x07954, 0x06aa0, 0x0ad50, 0x05b52, 0x04b60, 0x0a6e6, 0x0a4e0, 0x0d260, 0x0ea65, 0x0d530, // 2020-2029
        0x05aa0, 0x076a3, 0x096d0, 0x04afb, 0x04ad0, 0x0a4d0, 0x1d0b6, 0x0d250, 0x0d520, 0x0dd45, // 2030-2039
        0x0b5a0, 0x056d0, 0x055b2, 0x049b0, 0x0a577, 0x0a4b0, 0x0aa50, 0x1b255, 0x06d20, 0x0ada0, // 2040-2049
        0x14b63, 0x09370, 0x049f8, 0x04970, 0x064b0, 0x168a6, 0x0ea50, 0x06b20, 0x1a6c4, 0x0aae0, // 2050-2059
        0x0a2e0, 0x0d2e3, 0x0c960, 0x0d557, 0x0d4a0, 0x0da50, 0x05d55, 0x056a0, 0x0a6d0, 0x055d4, // 2060-2069
        0x052d0, 0x0a9b8, 0x0a950, 0x0b4a0, 0x0b6a6, 0x0ad50, 0x055a0, 0x0aba4, 0x0a5b0, 0x052b0, // 2070-2079
        0x0b273, 0x06930, 0x07337, 0x06aa0, 0x0ad50, 0x14b55, 0x04b60, 0x0a570, 0x054e4, 0x0d160, // 2080-2089
        0x0e968, 0x0d520, 0x0daa0, 0x16aa6, 0x056d0, 0x04ae0, 0x0a9d4, 0x0a2d0, 0x0d150, 0x0f252, // 2090-2099
        0x0d520, // 2100
    ];

    public const MONTH_CN = ['正', '二', '三', '四', '五', '六', '七', '八', '九', '十', '冬', '腊'];
    public const DAY_CN = [
        '初一', '初二', '初三', '初四', '初五', '初六', '初七', '初八', '初九', '初十',
        '十一', '十二', '十三', '十四', '十五', '十六', '十七', '十八', '十九', '二十',
        '廿一', '廿二', '廿三', '廿四', '廿五', '廿六', '廿七', '廿八', '廿九', '三十',
    ];
    public const SHENGXIAO = ['鼠', '牛', '虎', '兔', '龙', '蛇', '马', '羊', '猴', '鸡', '狗', '猪'];
    public const GAN = ['甲', '乙', '丙', '丁', '戊', '己', '庚', '辛', '壬', '癸'];
    public const ZHI = ['子', '丑', '寅', '卯', '辰', '巳', '午', '未', '申', '酉', '戌', '亥'];

    /** 某农历年闰哪个月，0 表示无闰月 */
    private static function leapMonth(int $y): int
    {
        return self::LUNAR_INFO[$y - 1900] & 0xf;
    }

    /** 闰月天数 */
    private static function leapDays(int $y): int
    {
        if (self::leapMonth($y) === 0) {
            return 0;
        }
        return (self::LUNAR_INFO[$y - 1900] & 0x10000) ? 30 : 29;
    }

    /** 某农历年某月（非闰月）的天数 */
    private static function monthDays(int $y, int $m): int
    {
        return (self::LUNAR_INFO[$y - 1900] & (0x10000 >> $m)) ? 30 : 29;
    }

    /** 某农历年总天数 */
    private static function yearDays(int $y): int
    {
        $sum = 348; // 12 个月 × 29 天
        for ($i = 0x8000; $i > 0x8; $i >>= 1) {
            if (self::LUNAR_INFO[$y - 1900] & $i) {
                $sum++;
            }
        }
        return $sum + self::leapDays($y);
    }

    /**
     * 公历转农历。
     * @return array{year:int,month:int,day:int,is_leap:bool,month_cn:string,day_cn:string,text:string,ganzhi_year:string,shengxiao:string}
     */
    public static function fromSolar(int $y, int $m, int $d): array
    {
        if ($y < 1900 || $y > 2100) {
            throw new InvalidArgumentException('农历转换仅支持 1900–2100 年');
        }
        // 基准日 1900-01-31 为农历 1900 年正月初一
        $base = strtotime('1900-01-31');
        $target = strtotime(sprintf('%04d-%02d-%02d', $y, $m, $d));
        $offset = (int) round(($target - $base) / 86400);

        $lYear = 1900;
        while ($lYear <= 2100) {
            $days = self::yearDays($lYear);
            if ($offset < $days) {
                break;
            }
            $offset -= $days;
            $lYear++;
        }

        $leap = self::leapMonth($lYear);
        $isLeap = false;
        $lMonth = 1;
        while ($lMonth <= 12) {
            $days = $isLeap ? self::leapDays($lYear) : self::monthDays($lYear, $lMonth);
            if ($offset < $days) {
                break;
            }
            $offset -= $days;
            // 闰月排在对应月份之后
            if ($leap === $lMonth && !$isLeap) {
                $isLeap = true;
            } else {
                if ($isLeap) {
                    $isLeap = false;
                }
                $lMonth++;
            }
        }
        $lDay = $offset + 1;

        $monthCn = ($isLeap ? '闰' : '') . self::MONTH_CN[$lMonth - 1] . '月';
        $dayCn = self::DAY_CN[$lDay - 1];
        // 农历年干支：以 1900 年庚子为基准
        $gz = self::GAN[($lYear - 4) % 10] . self::ZHI[($lYear - 4) % 12];

        return [
            'year'       => $lYear,
            'month'      => $lMonth,
            'day'        => $lDay,
            'is_leap'    => $isLeap,
            'month_cn'   => $monthCn,
            'day_cn'     => $dayCn,
            'text'       => $monthCn . $dayCn,
            'ganzhi_year'=> $gz,
            'shengxiao'  => self::SHENGXIAO[($lYear - 4) % 12],
        ];
    }
}
