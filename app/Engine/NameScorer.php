<?php
/**
 * 六维打分模型。
 * 维度：音韵 / 字义 / 五行 / 五格 / 生肖 / 字形，各 0–100，按权重加权得总分。
 * 所有规则与权重集中在 WEIGHTS 与各私有方法中，可整体替换。
 * 生肖维度属民俗参考，不构成命理结论。
 */
final class NameScorer
{
    public const WEIGHTS = [
        '音韵' => 0.15,
        '字义' => 0.20,
        '五行' => 0.25,
        '五格' => 0.20,
        '生肖' => 0.10,
        '字形' => 0.10,
    ];

    private const TONE_MAP = [
        'ā' => 1, 'á' => 2, 'ǎ' => 3, 'à' => 4,
        'ē' => 1, 'é' => 2, 'ě' => 3, 'è' => 4,
        'ī' => 1, 'í' => 2, 'ǐ' => 3, 'ì' => 4,
        'ō' => 1, 'ó' => 2, 'ǒ' => 3, 'ò' => 4,
        'ū' => 1, 'ú' => 2, 'ǔ' => 3, 'ù' => 4,
        'ǖ' => 1, 'ǘ' => 2, 'ǚ' => 3, 'ǜ' => 4, 'ü' => 5,
    ];

    /** 三合局：地支 → 局五行 */
    private const SANHE = [
        '申' => '水', '子' => '水', '辰' => '水',
        '亥' => '木', '卯' => '木', '未' => '木',
        '寅' => '火', '午' => '火', '戌' => '火',
        '巳' => '金', '酉' => '金', '丑' => '金',
    ];
    /** 六合：地支 → 合化五行 */
    private const LIUHE = [
        '子' => '土', '丑' => '土', '寅' => '木', '亥' => '木',
        '卯' => '火', '戌' => '火', '辰' => '金', '酉' => '金',
        '巳' => '水', '申' => '水', '午' => '土', '未' => '土',
    ];
    /** 六冲 */
    private const LIUCHONG = [
        '子' => '午', '丑' => '未', '寅' => '申', '卯' => '酉',
        '辰' => '戌', '巳' => '亥', '午' => '子', '未' => '丑',
        '申' => '寅', '酉' => '卯', '戌' => '辰', '亥' => '巳',
    ];

    public static function tone(string $pinyin): int
    {
        foreach (self::TONE_MAP as $ch => $t) {
            if (mb_strpos($pinyin, $ch) !== false) {
                return $t;
            }
        }
        return 5; // 轻声 / 未标调
    }

    public static function stripTone(string $pinyin): string
    {
        return strtr($pinyin, [
            'ā' => 'a', 'á' => 'a', 'ǎ' => 'a', 'à' => 'a',
            'ē' => 'e', 'é' => 'e', 'ě' => 'e', 'è' => 'e',
            'ī' => 'i', 'í' => 'i', 'ǐ' => 'i', 'ì' => 'i',
            'ō' => 'o', 'ó' => 'o', 'ǒ' => 'o', 'ò' => 'o',
            'ū' => 'u', 'ú' => 'u', 'ǔ' => 'u', 'ù' => 'u',
            'ǖ' => 'v', 'ǘ' => 'v', 'ǚ' => 'v', 'ǜ' => 'v', 'ü' => 'v',
        ]);
    }

    /** 生肖对应的宜 / 忌 五行（三合 + 六合 为喜，六冲为忌） */
    public static function shengxiaoWuxing(string $shengxiao): array
    {
        $zhi = array_search($shengxiao, Bazi::SHENGXIAO, true);
        if ($zhi === false) {
            return ['yi' => [], 'ji' => []];
        }
        $zhiChar = Bazi::ZHI[$zhi];
        $yi = array_values(array_unique(array_filter([self::SANHE[$zhiChar] ?? null, self::LIUHE[$zhiChar] ?? null])));
        $chongZhi = self::LIUCHONG[$zhiChar] ?? null;
        $ji = $chongZhi ? [Bazi::ZHI_WUXING[$chongZhi]] : [];
        $ji = array_values(array_diff($ji, $yi));
        return ['yi' => $yi, 'ji' => $ji];
    }

    /**
     * @param array $surnameData 姓氏字数据（可能为空）
     * @param array $nameData    名字字数据
     * @param array|null $wuge   五格结果（笔画缺失时为 null）
     * @param array $bazi        八字结果
     * @param array $poems       出处
     */
    public static function score(array $surnameData, array $nameData, ?array $wuge, array $bazi, array $poems = []): array
    {
        // 用字全部未收录时无法评分：直接返回空结果，交由调用方给出提示
        if (!$nameData) {
            return [
                'total'  => 0,
                'dims'   => [],
                'tags'   => [],
                'scorable' => false,
            ];
        }

        $dims = [];
        $dims['音韵'] = self::scoreYinyun($surnameData, $nameData);
        $dims['字义'] = self::scoreShiyi($nameData, $poems);
        $dims['五行'] = self::scoreWuxing($nameData, $bazi);
        $dims['五格'] = self::scoreWuge($wuge);
        $dims['生肖'] = self::scoreShengxiao($nameData, $bazi);
        $dims['字形'] = self::scoreZixing($nameData);

        $total = 0.0;
        $weightSum = 0.0;
        foreach ($dims as $k => $d) {
            $w = self::WEIGHTS[$k] ?? 0;
            if ($d['score'] === null) {
                continue; // 数据不足的维度不参与加权
            }
            $total += $d['score'] * $w;
            $weightSum += $w;
        }
        $total = $weightSum > 0 ? $total / $weightSum : 0;

        return [
            'total'    => (int) round($total),
            'dims'     => $dims,
            'tags'     => self::tags($dims, $nameData),
            'scorable' => true,
        ];
    }

    private static function clamp(float $v, float $min = 40, float $max = 100): int
    {
        return (int) round(max($min, min($max, $v)));
    }

    private static function scoreYinyun(array $surnameData, array $nameData): array
    {
        $score = 85.0;
        $notes = [];
        // $surnameData 已是姓氏各字的行列表（可能为空），直接拼接
        $all = array_merge($surnameData, $nameData);

        $toneSeq = [];
        $pySeq = [];
        foreach ($all as $d) {
            $py = (string) ($d['pinyin'] ?? '');
            $toneSeq[] = self::tone($py);
            $pySeq[] = self::stripTone($py);
        }

        for ($i = 1; $i < count($toneSeq); $i++) {
            if ($toneSeq[$i] === $toneSeq[$i - 1] && $toneSeq[$i] <= 4) {
                $score -= 8;
                $notes[] = '相邻字声调相同，读来略平';
                break;
            }
        }
        for ($i = 1; $i < count($pySeq); $i++) {
            if ($pySeq[$i] !== '' && $pySeq[$i] === $pySeq[$i - 1]) {
                $score -= 25;
                $notes[] = '名字与姓氏读音完全相同，易混淆';
                break;
            }
            // 前后任一字拼音缺失（如姓氏未收录）时不做声母比较，避免越界
            if ($pySeq[$i] !== '' && $pySeq[$i - 1] !== '' && $pySeq[$i][0] === $pySeq[$i - 1][0]) {
                $score -= 10;
                $notes[] = '相邻字声母相同，发音略拗';
                break;
            }
        }
        // 平仄相间加分
        for ($i = 1; $i < count($toneSeq); $i++) {
            $a = $toneSeq[$i - 1] <= 2 ? '平' : '仄';
            $b = $toneSeq[$i] <= 2 ? '平' : '仄';
            if ($a !== $b && $toneSeq[$i] <= 4) {
                $score += 5;
            }
        }
        if (!$notes) {
            $notes[] = '声调有起伏，读来顺口';
        }
        return ['score' => self::clamp($score), 'note' => implode('；', $notes)];
    }

    private static function scoreShiyi(array $nameData, array $poems): array
    {
        $score = 75.0;
        $notes = [];
        $withMeaning = 0;
        foreach ($nameData as $d) {
            if (!empty($d['meaning'])) {
                $score += 8;
                $withMeaning++;
            }
            if (isset($poems[$d['char']])) {
                $score += 6;
                $notes[] = $d['char'] . '字可溯源至' . $poems[$d['char']]['source'];
            }
        }
        if ($withMeaning === count($nameData) && !$notes) {
            $notes[] = '字义明确，寓意正向';
        }
        return ['score' => self::clamp($score), 'note' => implode('；', $notes) ?: '字义清晰'];
    }

    private static function scoreWuxing(array $nameData, array $bazi): array
    {
        $xiyong = $bazi['strength']['xiyong'] ?? [];
        $score = 70.0;
        $hit = 0;
        $detail = [];
        $missing = $bazi['missing'] ?? [];
        foreach ($nameData as $d) {
            if (($d['wuxing'] ?? '') === '') {
                $detail[] = $d['char'] . '五行未知，未计入';
                continue;
            }
            if (in_array($d['wuxing'], $xiyong, true)) {
                $score += 12;
                $hit++;
                $detail[] = $d['char'] . '(' . $d['wuxing'] . ')补喜用';
                // 八字所缺的五行优先补，缺什么补什么
                if (in_array($d['wuxing'], $missing, true)) {
                    $score += 6;
                    $detail[] = '恰补八字所缺之' . $d['wuxing'];
                }
            } else {
                $score -= 8;
                $detail[] = $d['char'] . '(' . $d['wuxing'] . ')非喜用';
            }
        }
        // 名字两字之间的五行关系：同属则补益偏枯，相克则不利，相生则顺畅
        if (count($nameData) === 2 && ($nameData[0]['wuxing'] ?? '') !== '' && ($nameData[1]['wuxing'] ?? '') !== '') {
            $a = $nameData[0]['wuxing'];
            $b = $nameData[1]['wuxing'];
            if ($a === $b) {
                $score -= 6;
                $detail[] = '两字同属' . $a . '，补益偏于单一';
            } elseif ((Wuxing::SHENG[$a] ?? '') === $b || (Wuxing::SHENG[$b] ?? '') === $a) {
                $score += 4;
                $detail[] = '两字五行相生';
            } elseif ((Wuxing::KE[$a] ?? '') === $b || (Wuxing::KE[$b] ?? '') === $a) {
                $score -= 8;
                $detail[] = '两字五行相克';
            }
        }
        return [
            'score' => self::clamp($score),
            'note'  => ($hit === count($nameData) ? '名字五行与喜用神相合：' : '五行匹配情况：') . implode('，', $detail),
        ];
    }

    private static function scoreWuge(?array $wuge): array
    {
        if ($wuge === null) {
            return ['score' => null, 'note' => '姓氏笔画未收录，五格未计算'];
        }
        $score = 70.0;
        $notes = [];
        foreach (['人格', '地格', '总格'] as $g) {
            $cell = $wuge['grids'][$g];
            if ($cell['level'] === '吉') {
                $score += 10;
            } else {
                $score -= 10;
                $notes[] = $g . '数理为凶（' . $cell['number'] . '）';
            }
        }
        // 三才相生
        $wx = [];
        foreach (['天格', '人格', '地格'] as $g) {
            $wx[] = $wuge['grids'][$g]['wuxing'];
        }
        if (Wuxing::SHENG[$wx[0]] === $wx[1] && Wuxing::SHENG[$wx[1]] === $wx[2]) {
            $score += 8;
            $notes[] = '三才相生，配置顺畅';
        } elseif ($wx[0] === $wx[1] || $wx[1] === $wx[2]) {
            $score += 2;
        } elseif (Wuxing::KE[$wx[1]] === $wx[2] || Wuxing::KE[$wx[0]] === $wx[1]) {
            $score -= 8;
            $notes[] = '三才相克，配置略滞';
        }
        return ['score' => self::clamp($score), 'note' => implode('；', $notes) ?: '五格数理配置良好'];
    }

    private static function scoreShengxiao(array $nameData, array $bazi): array
    {
        $sx = $bazi['shengxiao'] ?? '';
        $map = self::shengxiaoWuxing($sx);
        $score = 80.0;
        $notes = [];
        foreach ($nameData as $d) {
            if (($d['wuxing'] ?? '') === '') {
                continue;
            }
            if (in_array($d['wuxing'], $map['yi'], true)) {
                $score += 8;
            } elseif (in_array($d['wuxing'], $map['ji'], true)) {
                $score -= 10;
                $notes[] = $d['char'] . '与生肖' . $sx . '相冲';
            }
        }
        return [
            'score' => self::clamp($score),
            'note'  => $notes ? implode('；', $notes) : ('生肖' . $sx . '宜' . implode('', $map['yi']) . '，名字五行相合'),
        ];
    }

    private static function scoreZixing(array $nameData): array
    {
        $score = 82.0;
        $notes = [];
        if (count($nameData) === 2 && (int) $nameData[0]['strokes'] > 0 && (int) $nameData[1]['strokes'] > 0) {
            $diff = abs($nameData[0]['strokes'] - $nameData[1]['strokes']);
            if ($diff <= 6) {
                $score += 8;
                $notes[] = '两字笔画均衡，书写匀称';
            } else {
                $score -= 6;
                $notes[] = '两字笔画差距较大';
            }
            if ($nameData[0]['radical_key'] === $nameData[1]['radical_key']) {
                $score -= 5;
                $notes[] = '两字部首相同，字形重复';
            }
        }
        foreach ($nameData as $d) {
            if ((int) $d['is_common'] === 0) {
                $score -= 10;
                $notes[] = $d['char'] . '字较为生僻';
            }
        }
        return ['score' => self::clamp($score), 'note' => implode('；', $notes) ?: '字形简洁，易于书写'];
    }

    private static function tags(array $dims, array $nameData): array
    {
        $tags = [];
        foreach ($nameData as $d) {
            if (($d['wuxing'] ?? '') !== '') {
                $tags[] = $d['wuxing'] . '属性';
            }
        }
        if (($dims['五格']['score'] ?? 0) >= 88) {
            $tags[] = '五格大吉';
        }
        if (($dims['音韵']['score'] ?? 0) >= 88) {
            $tags[] = '音律顺口';
        }
        if (($dims['五行']['score'] ?? 0) >= 88) {
            $tags[] = '五行补益';
        }
        if (($dims['字义']['score'] ?? 0) >= 88) {
            $tags[] = '寓意隽永';
        }
        return array_values(array_unique($tags));
    }
}
