<?php
/**
 * 八维打分模型（v2）。
 * 维度：音韵 / 字义 / 五行 / 五格 / 生肖 / 字形，各 0–100，按权重加权得总分。
 *
 * v2 相对 v1 的变化：
 *   1) 分数下限由 40 放开到 0，各维度基准分下调，恢复区分度；
 *   2) 音韵改用真实声母/韵母判定，新增韵母叠韵与谐音禁忌检测；
 *   3) 字义改为「意象质量 + 褒贬」而非「有无释义」；
 *   4) 五行新增忌神惩罚；五格三才改为显式生克关系判定（含空值安全）；
 *   5) 生肖维度改用字根（部首）而非仅五行；
 *   6) 权重下调争议较大的五格/生肖，并把总分拆成「命理分」与「文化分」。
 *
 * 生肖、五格、81 数理均属民俗文化参考，不构成命理结论。
 */
final class NameScorer
{
    /** 综合权重（总和为 1） */
    /**
     * 权重结构向「像不像真人取的名字」倾斜：
     * 搭配（语义相承 / 气质一致 / 真实用名）权重最高，音韵与字义次之，
     * 独特度只做轻度调节，避免算法一味往冷僻字上跑。
     */
    public const WEIGHTS = [
        '搭配' => 0.24,
        '音韵' => 0.16,
        '字义' => 0.14,
        '独特' => 0.06,
        '五行' => 0.20,
        '五格' => 0.06,
        '生肖' => 0.04,
        '字形' => 0.10,
    ];

    /** 文化维度（音形义） */
    public const CULTURE_DIMS = ['音韵', '字义', '搭配', '独特', '字形'];
    /** 命理维度（民俗参考） */
    public const METAPHYSICS_DIMS = ['五行', '五格', '生肖'];

    /** 各维度基准分（下调后让加减分真正拉开区间） */
    private const BASE = [
        '音韵' => 55.0, '字义' => 50.0, '搭配' => 62.0, '独特' => 60.0,
        '五行' => 60.0, '五格' => 60.0, '生肖' => 65.0, '字形' => 65.0,
    ];

    /** 声母表（按长度优先匹配 zh/ch/sh） */
    private const SHENGMU_RE = '/^(zh|ch|sh|[bpmfdtnlgkhjqxrzcsyw])/u';

    private const TONE_MAP = [
        'ā' => 1, 'á' => 2, 'ǎ' => 3, 'à' => 4,
        'ē' => 1, 'é' => 2, 'ě' => 3, 'è' => 4,
        'ī' => 1, 'í' => 2, 'ǐ' => 3, 'ì' => 4,
        'ō' => 1, 'ó' => 2, 'ǒ' => 3, 'ò' => 4,
        'ū' => 1, 'ú' => 2, 'ǔ' => 3, 'ù' => 4,
        'ǖ' => 1, 'ǘ' => 2, 'ǚ' => 3, 'ǜ' => 4, 'ü' => 5,
    ];

    /**
     * 谐音禁忌表：全名去声调拼音 → 容易被调侃的词。
     * 只收录读音完全对应、且确属负面联想的条目；命中只做提示与扣分，不改判定。
     */
    private const TABOO = [
        'yangwei' => '阳痿', 'duziteng' => '肚子疼', 'shiting' => '尸停',
        'fanzui' => '犯罪', 'wangba' => '王八', 'shabi' => '傻逼',
        'bendan' => '笨蛋', 'feiwu' => '废物', 'liulang' => '流浪',
        'jibing' => '疾病', 'shibai' => '失败', 'daomei' => '倒霉',
        'pinqiong' => '贫穷', 'siwang' => '死亡', 'canji' => '残疾',
        'wuneng' => '无能', 'ruozhi' => '弱智', 'baichi' => '白痴',
        'laji' => '垃圾', 'choushi' => '丑事', 'shengdan' => '剩蛋',
        'duanming' => '短命', 'qigai' => '乞丐', 'shazhu' => '傻猪',
        'niubi' => '牛逼', 'wangcai' => '旺财',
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

    /**
     * 生肖 → 宜用 / 忌用「部首 key」。
     * 依据民俗三合、六合、六冲推导，与 Wuxing 无关；缺字根数据时回落到五行判定。
     */
    private const SX_RADICAL = [
        // 键名必须是字库里真实存在的 radical_key（见 qm_char.radical_key）。
        // 早先这张表混入了三类问题键，已逐一修正：
        //   1) 站内不存在（ma/che/shen/hou/yi/hai/hu/ren/niu/chou/dou/mao/quan/long/she）——直接移除；
        //   2) 同义异名（mi→mian 宀、yu2→yu 玉）——改为站内键名；
        //   3) 同名不同义（zhu 在站内是「竹」不是「猪」、tu 是「土」不是「兔」、si 是「糸」不是「蛇」）
        //      ——这类最危险，会把土部的字判成属鸡的忌用字，已全部移除。
        // 移除后部分生肖的忌用字根会变少甚至为空，这是字库覆盖面所限，页面已如实说明。
        '鼠' => ['yi' => ['shuip', 'kou', 'mian', 'yu'], 'ji' => ['huo']],
        '牛' => ['yi' => ['cao', 'shuip', 'mian', 'jin'], 'ji' => ['yang', 'xin']],
        '虎' => ['yi' => ['shan', 'mu', 'jin', 'huo'], 'ji' => ['shi']],
        '兔' => ['yi' => ['cao', 'mu', 'mian'], 'ji' => ['you']],
        '龙' => ['yi' => ['shuip', 'jin', 'yu'], 'ji' => ['tu', 'tian', 'mu', 'cao']],
        '蛇' => ['yi' => ['cao', 'mu', 'tian', 'shan'], 'ji' => []],
        '马' => ['yi' => ['cao', 'mian', 'mu', 'jin'], 'ji' => ['tian', 'shi']],
        '羊' => ['yi' => ['cao', 'mu', 'mian', 'kou'], 'ji' => ['shi']],
        '猴' => ['yi' => ['mu', 'jin', 'shan'], 'ji' => ['huo']],
        '鸡' => ['yi' => ['mian', 'shan', 'cao'], 'ji' => []],
        '狗' => ['yi' => ['jin', 'tian', 'shan'], 'ji' => ['yang']],
        '猪' => ['yi' => ['cao', 'mian', 'shuip'], 'ji' => []],
    ];

    /**
     * 生肖规则里原本列出、但站内字库没有对应部首的字根。
     * 这些字根在传统说法中有效，字库里却没有任何该部首的字可筛，
     * 因此不进 SX_RADICAL（否则会静默筛出空集，让人以为「该属相无忌用字」）。
     * 页面据此如实说明缺口，而不是假装覆盖完整。
     */
    public const SX_UNCOVERED = [
        '鼠' => ['马部', '车部'],
        '牛' => ['马部'],
        '虎' => ['身部', '犭部'],
        '兔' => ['车部'],
        '龙' => [],
        '蛇' => ['虎部', '亻部'],
        '马' => ['车部'],
        '羊' => ['牛部'],
        '猴' => ['虎部', '猪（豕部）'],
        '鸡' => ['兔（卯）', '犬部'],
        '狗' => ['龙部'],
        '猪' => ['蛇（虫部）', '犭部'],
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

    /** 取真实声母（zh/ch/sh 优先，避免把 zhao 与 zhang 判为同声母） */
    public static function shengmu(string $pinyinPlain): string
    {
        return preg_match(self::SHENGMU_RE, $pinyinPlain, $m) ? $m[1] : '';
    }

    /** 取韵母（去掉声母后的部分） */
    public static function yunmu(string $pinyinPlain): string
    {
        return preg_replace(self::SHENGMU_RE, '', $pinyinPlain) ?? '';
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
    public static function score(array $surnameData, array $nameData, ?array $wuge, array $bazi, array $poems = [], string $sex = ''): array
    {
        // 用字全部未收录时无法评分：直接返回空结果，交由调用方给出提示
        if (!$nameData) {
            return [
                'total'  => 0,
                'dims'   => [],
                'tags'   => [],
                'culture' => 0,
                'metaphysics' => 0,
                'scorable' => false,
            ];
        }

        $dims = [];
        $dims['音韵'] = self::scoreYinyun($surnameData, $nameData);
        $dims['字义'] = self::scoreShiyi($nameData, $poems);
        $dims['五行'] = self::scoreWuxing($nameData, $bazi);
        $dims['搭配'] = HumanTouch::scorePairing($nameData, $sex);
        $dims['独特'] = HumanTouch::scoreUniqueness($nameData);
        $dims['五格'] = self::scoreWuge($wuge);
        $dims['生肖'] = self::scoreShengxiao($nameData, $bazi);
        $dims['字形'] = self::scoreZixing($nameData);

        [$total, $culture, $metaphysics] = self::aggregate($dims);

        return [
            'total'    => $total,
            'dims'     => $dims,
            'tags'     => self::tags($dims, $nameData),
            'culture'  => $culture,
            'metaphysics' => $metaphysics,
            'scorable' => true,
        ];
    }

    /** 按有效维度归一：数据缺失的维度自动跳过，不用 0 分拉低总分 */
    private static function aggregate(array $dims): array
    {
        $total = 0.0; $wSum = 0.0;
        $cSum = 0.0; $cW = 0.0;
        $mSum = 0.0; $mW = 0.0;

        foreach ($dims as $k => $d) {
            if ($d['score'] === null) {
                continue;
            }
            $w = self::WEIGHTS[$k] ?? 0;
            $total += $d['score'] * $w;
            $wSum += $w;
            if (in_array($k, self::CULTURE_DIMS, true)) {
                $cSum += $d['score'] * $w; $cW += $w;
            } elseif (in_array($k, self::METAPHYSICS_DIMS, true)) {
                $mSum += $d['score'] * $w; $mW += $w;
            }
        }

        return [
            $wSum > 0 ? (int) round($total / $wSum) : 0,
            $cW > 0 ? (int) round($cSum / $cW) : 0,
            $mW > 0 ? (int) round($mSum / $mW) : 0,
        ];
    }

    private static function clamp(float $v, float $min = 0, float $max = 100): int
    {
        return (int) round(max($min, min($max, $v)));
    }

    private static function scoreYinyun(array $surnameData, array $nameData): array
    {
        $score = self::BASE['音韵'];
        $loss = [];
        $notes = [];
        $all = array_merge($surnameData, $nameData);

        $toneSeq = $pySeq = $smSeq = $ymSeq = [];
        foreach ($all as $d) {
            $py = (string) ($d['pinyin'] ?? '');
            $plain = self::stripTone($py);
            $toneSeq[] = self::tone($py);
            $pySeq[]   = $plain;
            $smSeq[]   = self::shengmu($plain);
            $ymSeq[]   = self::yunmu($plain);
        }
        $n = count($toneSeq);

        for ($i = 1; $i < $n; $i++) {
            // 完全相同读音：最严重
            if ($pySeq[$i] !== '' && $pySeq[$i] === $pySeq[$i - 1]) {
                $score -= 30;
                $loss[] = ['reason' => '相邻字读音完全相同，易混淆', 'points' => 30];
                $notes[] = '相邻字读音完全相同，易混淆';
                continue;
            }
            // 声母相同（韵母不同）→ 拗口
            if ($smSeq[$i] !== '' && $smSeq[$i] === $smSeq[$i - 1] && $ymSeq[$i] !== $ymSeq[$i - 1]) {
                $score -= 6;
                $loss[] = ['reason' => '相邻字声母相同，发音略拗', 'points' => 6];
                $notes[] = '相邻字声母相同，发音略拗';
            }
            // 韵母相同 → 叠韵
            if ($ymSeq[$i] !== '' && $ymSeq[$i] === $ymSeq[$i - 1]) {
                $score -= 5;
                $loss[] = ['reason' => '相邻字韵母相同，读来叠韵不响', 'points' => 5];
                $notes[] = '相邻字韵母相同，读来叠韵不响';
            }
            // 声调相同 → 平直
            if ($toneSeq[$i] <= 4 && $toneSeq[$i] === $toneSeq[$i - 1]) {
                $score -= 4;
                $loss[] = ['reason' => '相邻字声调相同，读来略平', 'points' => 4];
                $notes[] = '相邻字声调相同，读来略平';
            }
        }

        // 正向加分：声母、韵母、声调三个层面都拉开，才叫真正顺口
        for ($i = 1; $i < $n; $i++) {
            // 单项加分刻意压小：全部拉开也只到 85 分左右，满分留给真正顺口的组合
            if ($smSeq[$i] !== '' && $smSeq[$i - 1] !== '' && $smSeq[$i] !== $smSeq[$i - 1]) {
                $score += 3;
            }
            if ($ymSeq[$i] !== '' && $ymSeq[$i - 1] !== '' && $ymSeq[$i] !== $ymSeq[$i - 1]) {
                $score += 3;
                // 韵尾不同（如 -n 与 -ng）听感更分明
                if (self::rhymeTail($ymSeq[$i]) !== self::rhymeTail($ymSeq[$i - 1])) {
                    $score += 2;
                }
            }
            if ($toneSeq[$i] <= 4 && $toneSeq[$i - 1] <= 4) {
                $a = $toneSeq[$i - 1] <= 2 ? '平' : '仄';
                $b = $toneSeq[$i] <= 2 ? '平' : '仄';
                if ($a !== $b) {
                    $score += 5;
                }
                if ($toneSeq[$i] !== $toneSeq[$i - 1]) {
                    $score += 3;
                }
            }
        }

        // 谐音禁忌：整名（含姓）去声调拼音命中黑名单
        $plainAll = implode('', array_filter($pySeq));
        $hit = self::tabooHit($plainAll);
        if ($hit !== '') {
            $score -= 25;
            $loss[] = ['reason' => '整体读音接近「' . $hit . '」，存在谐音歧义风险', 'points' => 25];
            $notes[] = '整体读音接近「' . $hit . '」，存在谐音歧义风险';
        }

        if (!$notes) {
            $notes[] = '声调有起伏，读来顺口';
        }
        return ['score' => self::clamp($score), 'note' => implode('；', $notes), 'loss' => $loss];
    }


    /**
     * 各维度的实际基准分（未扣分、未加分时的起点）。
     *
     * 公开出来是为了回答「这一项只有 50 分，为什么没有扣分项」：
     * 分数低不等于被扣了分，有些维度起点本身就低，靠加分项往上走。
     * 注意搭配的起点在 HumanTouch 里，独特是按用字热度百分位动态计算的，没有固定基准。
     */
    public static function baseScores(): array
    {
        return [
            '音韵' => self::BASE['音韵'],
            '字义' => self::BASE['字义'],
            '五行' => self::BASE['五行'],
            '五格' => self::BASE['五格'],
            '生肖' => self::BASE['生肖'],
            '字形' => self::BASE['字形'],
            '搭配' => 55.0,
            '独特' => null,
        ];
    }

    /** 生肖宜用 / 忌用字根（供生肖起名栏目页复用同一套口径） */
    public static function shengxiaoRoots(string $sx): array
    {
        $r = self::SX_RADICAL[$sx] ?? ['yi' => [], 'ji' => []];
        return ['yi' => array_values($r['yi']), 'ji' => array_values($r['ji'])];
    }

    /** 韵尾：-n / -ng / 儿化，用于判断韵母听感是否分明 */
    private static function rhymeTail(string $yun): string
    {
        return preg_match('/(ng|n|r)$/u', $yun, $m) ? $m[1] : '';
    }

    /** 谐音黑名单匹配：先整串命中，再按名字部分（去姓）命中 */
    private static function tabooHit(string $plain): string
    {
        if ($plain === '') {
            return '';
        }
        foreach (self::TABOO as $py => $word) {
            if (str_contains($plain, $py)) {
                return $word;
            }
        }
        return '';
    }

    private static function scoreShiyi(array $nameData, array $poems): array
    {
        $score = self::BASE['字义'];
        $loss = [];
        $notes = [];
        $preferred = ['自然', '品格'];

        foreach ($nameData as $d) {
            $imagery = (string) ($d['imagery'] ?? '');
            $meaning = (string) ($d['meaning'] ?? '');

            if ($meaning !== '') {
                $score += 2;
            }
            if ($imagery !== '') {
                $score += 4;
                if (in_array($imagery, $preferred, true)) {
                    $score += 4;
                }
            }
            if (isset($poems[$d['char']])) {
                $score += 10;
                $notes[] = $d['char'] . '字可溯源至' . $poems[$d['char']]['source'];
            }
            if (($d['polarity'] ?? '') === 'negative') {
                $score -= 25;
                $loss[] = ['reason' => $d['char'] . '字含贬义或歧义，慎用', 'points' => 25];
                $notes[] = $d['char'] . '字含贬义或歧义，慎用';
            }
            if ((int) ($d['is_common'] ?? 1) === 0) {
                $score -= 8;
                $loss[] = ['reason' => $d['char'] . '字不属常用字，书写与录入成本偏高', 'points' => 8];
            }
        }

        if (!$notes) {
            $notes[] = '字义明确，寓意正向';
        }
        return ['score' => self::clamp($score), 'note' => implode('；', $notes), 'loss' => $loss];
    }

    private static function scoreWuxing(array $nameData, array $bazi): array
    {
        $loss = [];
        $xiyong = $bazi['strength']['xiyong'] ?? [];
        $jishen = $bazi['strength']['ji'] ?? ($bazi['strength']['jishen'] ?? []);
        $score = self::BASE['五行'];
        $hit = 0;
        $known = 0;
        $detail = [];
        $missing = $bazi['missing'] ?? [];

        foreach ($nameData as $d) {
            $wx = (string) ($d['wuxing'] ?? '');
            if ($wx === '') {
                $detail[] = $d['char'] . '五行未知，未计入';
                continue;
            }
            $known++;
            if (in_array($wx, $xiyong, true)) {
                // 命局喜用：补之为吉
                $score += 14;
                $hit++;
                $detail[] = $d['char'] . '(' . $wx . ')补喜用';
                // 恰为命局所缺，补益更直接（前提是该五行属喜用，非机械「缺什么补什么」）
                if (in_array($wx, $missing, true)) {
                    $score += 6;
                    $detail[] = '恰补命局所缺之' . $wx;
                }
            } elseif (in_array($wx, $jishen, true)) {
                // 忌神：补之反损
                $score -= 16;
                $loss[] = ['reason' => $d['char'] . '(' . $wx . ')为忌神，不利', 'points' => 16];
                $detail[] = $d['char'] . '(' . $wx . ')为忌神，不利';
            } else {
                $score -= 6;
                $loss[] = ['reason' => $d['char'] . '(' . $wx . ')非喜用', 'points' => 6];
                $detail[] = $d['char'] . '(' . $wx . ')非喜用';
            }
        }

        // 名字两字之间的五行关系
        if (count($nameData) === 2) {
            $a = (string) ($nameData[0]['wuxing'] ?? '');
            $b = (string) ($nameData[1]['wuxing'] ?? '');
            if ($a !== '' && $b !== '') {
                if ($a === $b) {
                    $score -= 6;
                    $loss[] = ['reason' => '两字同属' . $a . '，补益偏于单一', 'points' => 6];
                    $detail[] = '两字同属' . $a . '，补益偏于单一';
                } elseif ((Wuxing::SHENG[$a] ?? '') === $b || (Wuxing::SHENG[$b] ?? '') === $a) {
                    $score += 5;
                    $detail[] = '两字五行相生';
                } elseif ((Wuxing::KE[$a] ?? '') === $b || (Wuxing::KE[$b] ?? '') === $a) {
                    $score -= 8;
                    $loss[] = ['reason' => '两字五行相克', 'points' => 8];
                    $detail[] = '两字五行相克';
                }
            }
        }

        $allHit = $known > 0 && $hit === $known;
        return [
            'score' => self::clamp($score),
            'note'  => ($allHit ? '名字五行与喜用神相合：' : '五行匹配情况：') . implode('，', $detail),
        ];
    }

    private static function scoreWuge(?array $wuge): array
    {
        $loss = [];
        if ($wuge === null) {
            return ['score' => null, 'note' => '姓氏笔画未收录，五格未计算'];
        }
        $score = self::BASE['五格'];
        $notes = [];

        foreach (['人格', '地格', '总格'] as $g) {
            $cell = $wuge['grids'][$g] ?? null;
            if (!$cell) {
                continue;
            }
            if ($cell['level'] === '吉') {
                $score += 12;
            } else {
                $score -= 12;
                $loss[] = ['reason' => $g . '数理为凶（' . $cell['number'] . '）', 'points' => 12];
                $notes[] = $g . '数理为凶（' . $cell['number'] . '）';
            }
        }

        // 三才：显式判定相邻两格的五行关系（空值安全）
        $wx = [];
        foreach (['天格', '人格', '地格'] as $g) {
            $wx[] = (string) ($wuge['grids'][$g]['wuxing'] ?? '');
        }
        $rel = static function (string $a, string $b): string {
            if ($a === '' || $b === '') {
                return 'unknown';
            }
            if ($a === $b) {
                return 'same';
            }
            if ((Wuxing::SHENG[$a] ?? '') === $b || (Wuxing::SHENG[$b] ?? '') === $a) {
                return 'sheng';
            }
            if ((Wuxing::KE[$a] ?? '') === $b || (Wuxing::KE[$b] ?? '') === $a) {
                return 'ke';
            }
            return 'none';
        };
        $r1 = $rel($wx[0], $wx[1]); // 天格 → 人格
        $r2 = $rel($wx[1], $wx[2]); // 人格 → 地格
        if ($r1 === 'ke' || $r2 === 'ke') {
            $score -= 10;
            $loss[] = ['reason' => '三才相克，配置略滞', 'points' => 10];
            $notes[] = '三才相克，配置略滞';
        } elseif ($r1 === 'sheng' && $r2 === 'sheng') {
            $score += 10;
            $notes[] = '三才相生，配置顺畅';
        } elseif ($r1 === 'same' || $r2 === 'same') {
            $score += 3;
        } else {
            $score += 1;
        }

        return ['score' => self::clamp($score), 'note' => implode('；', $notes) ?: '五格数理配置良好', 'loss' => $loss];
    }

    private static function scoreShengxiao(array $nameData, array $bazi): array
    {
        $loss = [];
        $sx = (string) ($bazi['shengxiao'] ?? '');
        $map = self::shengxiaoWuxing($sx);
        $roots = self::SX_RADICAL[$sx] ?? ['yi' => [], 'ji' => []];
        $score = self::BASE['生肖'];
        $notes = [];
        $hits = [];

        foreach ($nameData as $d) {
            $rk = (string) ($d['radical_key'] ?? '');
            $wx = (string) ($d['wuxing'] ?? '');

            // 优先按字根判定（民俗生肖宜忌的实际依据）
            if ($rk !== '' && $roots['yi'] && in_array($rk, $roots['yi'], true)) {
                $score += 10;
                $hits[] = $d['char'] . '（' . ($d['radical'] ?? '') . '部）合生肖' . $sx . '宜用字根';
                continue;
            }
            if ($rk !== '' && $roots['ji'] && in_array($rk, $roots['ji'], true)) {
                $score -= 12;
                $loss[] = ['reason' => $d['char'] . '（' . ($d['radical'] ?? '') . '部）犯生肖' . $sx . '忌用字根', 'points' => 12];
                $notes[] = $d['char'] . '（' . ($d['radical'] ?? '') . '部）犯生肖' . $sx . '忌用字根';
                continue;
            }
            // 无字根命中时回落到五行
            if ($wx === '') {
                continue;
            }
            if (in_array($wx, $map['yi'], true)) {
                $score += 6;
            } elseif (in_array($wx, $map['ji'], true)) {
                $score -= 10;
                $loss[] = ['reason' => $d['char'] . '与生肖' . $sx . '相冲', 'points' => 10];
                $notes[] = $d['char'] . '与生肖' . $sx . '相冲';
            }
        }

        $note = $notes
            ? implode('；', $notes)
            : ($hits ? implode('；', $hits) : ('生肖' . $sx . '宜' . implode('', $map['yi']) . '，名字五行相合'));
        return ['score' => self::clamp($score), 'note' => $note, 'loss' => $loss];
    }

    private static function scoreZixing(array $nameData): array
    {
        $score = self::BASE['字形'];
        $loss = [];
        $notes = [];

        if (count($nameData) === 2
            && (int) ($nameData[0]['strokes'] ?? 0) > 0
            && (int) ($nameData[1]['strokes'] ?? 0) > 0) {
            $diff = abs((int) $nameData[0]['strokes'] - (int) $nameData[1]['strokes']);
            if ($diff <= 6) {
                $score += 10;
                $notes[] = '两字笔画均衡，书写匀称';
            } else {
                $score -= 8;
                $loss[] = ['reason' => '两字笔画差距较大，书写失衡', 'points' => 8];
                $notes[] = '两字笔画差距较大，书写失衡';
            }
            if (($nameData[0]['radical_key'] ?? '') !== ''
                && $nameData[0]['radical_key'] === ($nameData[1]['radical_key'] ?? '')) {
                $score -= 8;
                $loss[] = ['reason' => '两字部首相同，字形重复', 'points' => 8];
                $notes[] = '两字部首相同，字形重复';
            }
            // 结构搭配：上下 / 左右 / 独体，错落为佳
            $s1 = (string) ($nameData[0]['structure'] ?? '');
            $s2 = (string) ($nameData[1]['structure'] ?? '');
            if ($s1 !== '' && $s2 !== '') {
                $score += $s1 !== $s2 ? 4 : 0;
            }
        }

        foreach ($nameData as $d) {
            if ((int) ($d['is_common'] ?? 1) === 0) {
                $score -= 12;
                $loss[] = ['reason' => $d['char'] . '字较为生僻', 'points' => 12];
                $notes[] = $d['char'] . '字较为生僻';
            }
        }

        return ['score' => self::clamp($score), 'note' => implode('；', $notes) ?: '字形简洁，易于书写', 'loss' => $loss];
    }

    private static function tags(array $dims, array $nameData): array
    {
        $tags = [];
        foreach ($nameData as $d) {
            if (($d['wuxing'] ?? '') !== '') {
                $tags[] = $d['wuxing'] . '属性';
            }
        }
        if (($dims['五格']['score'] ?? 0) >= 85) {
            $tags[] = '五格大吉';
        }
        if (($dims['音韵']['score'] ?? 0) >= 85) {
            $tags[] = '音律顺口';
        }
        if (($dims['五行']['score'] ?? 0) >= 85) {
            $tags[] = '五行补益';
        }
        if (($dims['字义']['score'] ?? 0) >= 85) {
            $tags[] = '寓意隽永';
        }
        if (($dims['生肖']['score'] ?? 0) >= 85) {
            $tags[] = '合生肖';
        }
        if (($dims['字形']['score'] ?? 0) >= 85) {
            $tags[] = '字形匀称';
        }
        if (($dims['搭配']['score'] ?? 0) >= 85) {
            $tags[] = '意象相承';
        }
        if (($dims['独特']['score'] ?? 0) >= 85) {
            $tags[] = '撞名概率低';
        }
        return array_values(array_unique($tags));
    }
}
