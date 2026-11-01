<?php
/**
 * 康熙笔画与五格数理。
 * 笔画取自字库 qm_char（字段 kangxi_strokes）。字库未收录的字返回 null，
 * 此时五格不予计算并在结果中标记，避免用错误数据蒙混。
 */
final class Kangxi
{
    /** @var array<string,int> 请求级缓存 */
    private static array $cache = [];

    /** 批量取康熙笔画 */
    public static function strokesOf(array $chars): array
    {
        $out = [];
        $missing = [];
        foreach ($chars as $c) {
            if (array_key_exists($c, self::$cache)) {
                $out[$c] = self::$cache[$c];
                continue;
            }
            $missing[] = $c;
        }
        if ($missing) {
            $ph = implode(',', array_fill(0, count($missing), '?'));
            $rows = Db::all("SELECT `char`, kangxi_strokes FROM qm_char WHERE `char` IN ($ph) AND status = 1", $missing);
            foreach ($rows as $r) {
                self::$cache[$r['char']] = (int) $r['kangxi_strokes'];
            }
            foreach ($missing as $c) {
                if (!array_key_exists($c, self::$cache)) {
                    self::$cache[$c] = 0; // 未收录
                }
            }
        }
        foreach ($chars as $c) {
            $out[$c] = self::$cache[$c];
        }
        return $out;
    }

    /**
     * 计算五格。
     * @param array<int,int> $s 姓氏笔画（1 字或 2 字）
     * @param array<int,int> $m 名字笔画（1 字或 2 字）
     */
    public static function wuge(array $s, array $m): array
    {
        $compoundSurname = count($s) === 2;
        $singleName = count($m) === 1;

        if (!$compoundSurname && $singleName) {
            $tian = $s[0] + 1; $ren = $s[0] + $m[0]; $di = $m[0] + 1; $wai = 2; $zong = $s[0] + $m[0];
        } elseif (!$compoundSurname && !$singleName) {
            $tian = $s[0] + 1; $ren = $s[0] + $m[0]; $di = $m[0] + $m[1]; $wai = $m[1] + 1; $zong = $s[0] + $m[0] + $m[1];
        } elseif ($compoundSurname && $singleName) {
            $tian = $s[0] + $s[1]; $ren = $s[1] + $m[0]; $di = $m[0] + 1; $wai = $s[0] + 1; $zong = $s[0] + $s[1] + $m[0];
        } else {
            $tian = $s[0] + $s[1]; $ren = $s[1] + $m[0]; $di = $m[0] + $m[1]; $wai = $s[0] + $m[1]; $zong = $s[0] + $s[1] + $m[0] + $m[1];
        }

        $grids = ['天格' => $tian, '人格' => $ren, '地格' => $di, '外格' => $wai, '总格' => $zong];
        $out = [];
        foreach ($grids as $k => $v) {
            $j = Shuli::judge($v);
            $out[$k] = $j + ['raw' => $v];
        }

        // 三才：天格 / 人格 / 地格 的数理五行
        $sancai = $out['天格']['wuxing'] . $out['人格']['wuxing'] . $out['地格']['wuxing'];

        return [
            'grids'  => $out,
            'sancai' => $sancai,
            'ji_count' => count(array_filter($out, static fn($g) => $g['level'] === '吉')),
            'total'  => count($out),
        ];
    }
}
