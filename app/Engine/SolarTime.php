<?php
/**
 * 真太阳时校正。
 * 北京时间以东经 120° 为标准，出生地经度每偏离 1° 相差 4 分钟；
 * 再叠加「均时差」（地球轨道偏心率与黄赤交角造成，全年在 ±16 分钟之间）。
 *
 * 公式为天文近似式，精度约 ±1 分钟，用于把时辰归到正确的时柱，不用于其他用途。
 */
final class SolarTime
{
    /** 东经 120° 对应的标准经线（北京时间） */
    private const STD_MERIDIAN = 120.0;

    /**
     * @return array{datetime:string, offset_min:float, lon_min:float, eot_min:float, note:string}
     */
    public static function correct(string $datetime, float $longitude): array
    {
        $ts = strtotime($datetime);
        if ($ts === false) {
            return ['datetime' => $datetime, 'offset_min' => 0.0, 'lon_min' => 0.0, 'eot_min' => 0.0,
                    'note' => '时间格式无法识别，未做真太阳时校正'];
        }

        // 经度时差：每偏离标准经线 1° 计 4 分钟
        $lonMin = ($longitude - self::STD_MERIDIAN) * 4.0;
        // 均时差
        $eotMin = self::equationOfTime($ts);
        $offset = $lonMin + $eotMin;

        $corrected = date('Y-m-d H:i', (int) round($ts + $offset * 60));

        $sign = $offset >= 0 ? '+' : '-';
        $note = sprintf(
            '已按东经 %.2f° 做真太阳时校正：经度时差 %+.1f 分钟，均时差 %+.1f 分钟，合计 %s%.1f 分钟，校正后为 %s。',
            $longitude, $lonMin, $eotMin, $sign, abs($offset), $corrected
        );

        return [
            'datetime'   => $corrected,
            'offset_min' => round($offset, 1),
            'lon_min'    => round($lonMin, 1),
            'eot_min'    => round($eotMin, 1),
            'note'       => $note,
        ];
    }

    /** 均时差（分钟），Spencer 近似式 */
    public static function equationOfTime(int $ts): float
    {
        $n = (int) date('z', $ts) + 1;             // 年积日 1–366
        $b = 2 * M_PI * ($n - 81) / 364.0;
        return 9.87 * sin(2 * $b) - 7.53 * cos($b) - 1.5 * sin($b);
    }
}
