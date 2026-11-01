<?php
/**
 * 节气与太阳黄经。
 * 采用 Meeus 低精度太阳视黄经公式，精度约 ±0.01°（≈ ±15 分钟），
 * 足以判定八字月柱的节气分界；若需秒级精度应替换为完整 VSOP87 实现。
 */
final class SolarTerm
{
    /** 十二「节」（非中气）对应的太阳黄经，用于划分月柱 */
    public const JIE = [
        315 => '立春', 345 => '惊蛰', 15 => '清明', 45 => '立夏', 75 => '芒种',
        105 => '小暑', 135 => '立秋', 165 => '白露', 195 => '寒露', 225 => '立冬',
        255 => '大雪', 285 => '小寒',
    ];

    public static function jd(float $ts): float
    {
        return $ts / 86400.0 + 2440587.5;
    }

    public static function ts(float $jd): float
    {
        return ($jd - 2440587.5) * 86400.0;
    }

    /** 太阳视黄经（度，0–360） */
    public static function sunLongitude(float $jd): float
    {
        $T  = ($jd - 2451545.0) / 36525.0;
        $L0 = 280.46646 + 36000.76983 * $T + 0.0003032 * $T * $T;
        $M  = 357.52911 + 35999.05029 * $T - 0.0001537 * $T * $T;
        $Mr = deg2rad(self::norm360($M));
        $C  = (1.914602 - 0.004817 * $T - 0.000014 * $T * $T) * sin($Mr)
            + (0.019993 - 0.000101 * $T) * sin(2 * $Mr)
            + 0.000289 * sin(3 * $Mr);
        $trueLong = $L0 + $C;
        $omega = 125.04 - 1934.136 * $T;
        $apparent = $trueLong - 0.00569 - 0.00478 * sin(deg2rad($omega));
        return self::norm360($apparent);
    }

    /** 求太阳黄经等于 $deg 的时刻（unix 时间戳），从 $guess 附近迭代逼近 */
    public static function solveLongitude(float $deg, float $guess): float
    {
        $ts = $guess;
        for ($i = 0; $i < 12; $i++) {
            $lon  = self::sunLongitude(self::jd($ts));
            $diff = self::norm180($deg - $lon);
            if (abs($diff) < 1e-7) {
                break;
            }
            // 太阳平均每日行约 0.9856°，据此换算时间增量
            $ts += $diff * (86400.0 / 0.98564736);
        }
        return $ts;
    }

    /** 某公历年的立春时刻 */
    public static function lichunTs(int $year): float
    {
        $guess = mktime(12, 0, 0, 2, 4, $year);
        return self::solveLongitude(315, (float) $guess);
    }

    /** 由太阳黄经判定月支序号（寅=2 … 丑=1） */
    public static function monthZhiIndex(float $sunLongitude): int
    {
        $lon = self::norm360($sunLongitude);
        // 立春 315° 起为寅月，每 30° 一个月
        $offset = (int) floor(self::norm360($lon - 315) / 30);
        return (2 + $offset) % 12;
    }

    public static function norm360(float $x): float
    {
        $r = fmod($x, 360.0);
        return $r < 0 ? $r + 360.0 : $r;
    }

    public static function norm180(float $x): float
    {
        $r = self::norm360($x);
        return $r > 180 ? $r - 360 : $r;
    }
}
