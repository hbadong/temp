<?php
/**
 * 五行基础关系。所有命理口径集中在此，便于按流派调整。
 */
final class Wuxing
{
    public const ALL = ['金', '木', '水', '火', '土'];

    /** 相生：生我者为我之印 */
    public const SHENG = ['木' => '火', '火' => '土', '土' => '金', '金' => '水', '水' => '木'];

    /** 相克 */
    public const KE = ['木' => '土', '土' => '水', '水' => '火', '火' => '金', '金' => '木'];

    public static function shengMe(string $wx): string
    {
        return array_search($wx, self::SHENG, true) ?: $wx;
    }

    public static function iSheng(string $wx): string
    {
        return self::SHENG[$wx] ?? $wx;
    }

    public static function keMe(string $wx): string
    {
        return array_search($wx, self::KE, true) ?: $wx;
    }

    public static function iKe(string $wx): string
    {
        return self::KE[$wx] ?? $wx;
    }

    /** 天干阴阳 */
    public const GAN_YINYANG = [
        '甲' => '阳', '乙' => '阴', '丙' => '阳', '丁' => '阴', '戊' => '阳',
        '己' => '阴', '庚' => '阳', '辛' => '阴', '壬' => '阳', '癸' => '阴',
    ];

    /**
     * 十神类别（相对日主）：比劫 / 印星 / 食伤 / 财星 / 官杀。
     * 入参为天干，内部先折算成五行再判断；用于日主强弱的同类/异类归并。
     */
    public static function tenGod(string $dayMaster, string $target): string
    {
        $dm = Bazi::GAN_WUXING[$dayMaster] ?? '';
        $tg = Bazi::GAN_WUXING[$target] ?? '';
        if ($dm === '' || $tg === '') {
            return '—';
        }
        if ($dm === $tg) {
            return '比劫';
        }
        if (self::shengMe($dm) === $tg) {
            return '印星';
        }
        if (self::iSheng($dm) === $tg) {
            return '食伤';
        }
        if (self::iKe($dm) === $tg) {
            return '财星';
        }
        return '官杀';
    }

    /**
     * 具体十神（相对日主）：比肩/劫财、正印/偏印、食神/伤官、正财/偏财、正官/七杀。
     * 同阴阳为「偏」（比肩、偏印、食神、偏财、七杀），异阴阳为「正」。
     */
    public static function tenGodDetail(string $dayMaster, string $target): string
    {
        $dm = Bazi::GAN_WUXING[$dayMaster] ?? '';
        $tg = Bazi::GAN_WUXING[$target] ?? '';
        if ($dm === '' || $tg === '') {
            return '—';
        }
        $same = (self::GAN_YINYANG[$dayMaster] ?? '') === (self::GAN_YINYANG[$target] ?? '');
        if ($dm === $tg) {
            return $same ? '比肩' : '劫财';
        }
        if (self::shengMe($dm) === $tg) {
            return $same ? '偏印' : '正印';
        }
        if (self::iSheng($dm) === $tg) {
            return $same ? '食神' : '伤官';
        }
        if (self::iKe($dm) === $tg) {
            return $same ? '偏财' : '正财';
        }
        return $same ? '七杀' : '正官';
    }

    /** 统计五行分布 */
    public static function count(array $list): array
    {
        $out = array_fill_keys(self::ALL, 0);
        foreach ($list as $wx) {
            if (isset($out[$wx])) {
                $out[$wx]++;
            }
        }
        return $out;
    }

    public static function missing(array $counts): array
    {
        return array_values(array_keys(array_filter($counts, static fn($n) => $n === 0)));
    }
}
