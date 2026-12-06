<?php
/**
 * 「真人感」评分：让机器组合出来的名字更接近家长实际会选的名字。
 *
 * 机械打分器把两个字各自算分再相加，产出的名字往往语义不搭（如「秋朋」「朋桂」）。
 * 真人起名时真正在意的四件事，本类逐一量化：
 *   1) 两字语义域是否相承（同域 / 同大类 / 跨大类）
 *   2) 气质是否一致（柔美字与刚硬字并置最忌讳）
 *   3) 性别倾向是否冲突（男字女字混搭）
 *   4) 时代感（上一代高频字用于新生儿会显旧）
 * 另给出「独特度」：按站内用字热度估算撞名概率。
 *
 * 语义域、气质、时代感三个字段随字库一起维护（见 bin/build_data.php），
 * 缺失时按部首回落，不会因数据不全而报错。
 */
final class HumanTouch
{
    /** 语义域 → 大类 */
    public const DOMAIN_CLASS = [
        '时令' => '自然', '天象' => '自然', '水文' => '自然', '草木' => '自然', '山石' => '自然',
        '德行' => '人文', '才学' => '人文', '宫室' => '人文', '姿容' => '人文', '人伦' => '人文',
        '玉石' => '器物', '金器' => '器物', '织物' => '器物', '舟车' => '器物',
    ];

    /** 部首 → 语义域回落表（字库未标注 semantic 时使用） */
    private const RADICAL_DOMAIN = [
        'huo' => '天象', 'shuip' => '水文', 'shui' => '水文', 'yurain' => '天象',
        'cao' => '草木', 'mu' => '草木', 'zhu' => '草木', 'he' => '草木',
        'shan' => '山石', 'shi' => '山石', 'tu' => '山石', 'tian' => '山石', 'fu' => '山石',
        'yu' => '玉石', 'jin' => '金器', 'jinp' => '金器', 'dao' => '金器', 'li2' => '德行',
        'kou' => '德行', 'yan' => '才学', 'bei' => '器物', 'bai' => '天象', 'you' => '时令',
        'xin' => '德行', 'li' => '德行', 'nv' => '姿容', 'mueye' => '才学',
        'mian' => '宫室', 'yang' => '德行', 'gong' => '才学', 'zi' => '人伦',
        'yue' => '天象', 'yufish' => '水文', 'xuan' => '才学', 'si' => '织物', 'jinbu' => '织物',
        'zhou' => '舟车',
    ];

    /**
     * 真实高频双字名（站内整理）。
     * 语言里真实存在的名字搭配是有限集合，命中说明这个组合经过现实使用检验，
     * 比纯规则拼出来的组合更「像名字」。只做加分项，不构成白名单限制。
     */
    private const REAL_NAMES = '子涵 梓涵 雨桐 思远 婉如 明远 清和 嘉言 安然 浩然 欣怡 沐辰 若曦 可欣 佳怡 雨萱 诗涵 若涵 紫涵 雨欣 泽宇 思源 明诚 静怡 婉婷 诗雨 紫萱 若萱 语涵 佳琪 欣妍 子萱 梓萱 心怡 佳宁 若雪 沐晴 语彤 书瑶 若彤 静姝 婉清 沁瑶 玥彤 芷若 芷晴 佳玥 沐瑶 清瑶 明泽 睿泽 宇宸 宸宇 逸帆 松涛 云舒 云熙 星宇 星河 晓月 秋月 志远 志明 弘毅 思齐 嘉树 乔木 松风 兰心 玉洁 冰清 明月 清风 清越 一鸣 思彤 雨琪 怡然 岱筠 岱峰 泽楷 楷瑞 瑞泽 瑶琴 瑾瑜 瑜瑾 涵予 予涵 依诺 若彤 嘉懿 懿嘉 晨曦 曦晨 晴岚 岚晴 雨薇 薇雨 沐阳 阳沐 辰逸 逸辰 昊然 然昊 泽轩 轩泽 皓宇 宇皓 锦程 程锦 锐泽 泽锐 铭轩 轩铭 清源 源清 秋雨 雨秋 春雨 竹青 青竹 兰馨 馨兰 玉婷 婷玉';

    /** 上一代高频用字：用于新生儿名字会显旧 */
    private const DATED = '秀桂芬凤娟淑兰强伟军建国艳霞翠娣';

    /** 取语义域：优先用字库字段，缺失时按部首回落 */
    public static function domain(array $d): string
    {
        $s = (string) ($d['semantic'] ?? '');
        if ($s !== '' && isset(self::DOMAIN_CLASS[$s])) {
            return $s;
        }
        return self::RADICAL_DOMAIN[(string) ($d['radical_key'] ?? '')] ?? '';
    }

    public static function domainClass(string $domain): string
    {
        return self::DOMAIN_CLASS[$domain] ?? '';
    }

    /** 取气质：柔 / 刚 / 中（缺失按「中」处理） */
    public static function tone(array $d): string
    {
        $t = (string) ($d['tone'] ?? '');
        return in_array($t, ['柔', '刚', '中'], true) ? $t : '中';
    }

    public static function isDated(array $d): bool
    {
        $era = (string) ($d['era'] ?? '');
        if ($era !== '') {
            return $era === 'dated';
        }
        return mb_strpos(self::DATED, (string) ($d['char'] ?? '')) !== false;
    }

    /**
     * 搭配维度：两字语义域 + 气质 + 性别倾向 + 时代感。
     * 单字名只做气质、性别与时代感检查。
     */
    public static function scorePairing(array $nameData, string $sex = ''): array
    {
        $loss = [];
        $score = 55.0;
        $notes = [];

        if (count($nameData) >= 2) {
            $a = $nameData[0];
            $b = $nameData[1];
            $da = self::domain($a);
            $db = self::domain($b);

            if ($da !== '' && $db !== '') {
                if ($da === $db) {
                    $score += 20;
                    $notes[] = '两字同属「' . $da . '」，意象统一';
                } elseif (self::domainClass($da) === self::domainClass($db)) {
                    $score += 13;
                    $notes[] = '两字同属' . self::domainClass($da) . '类意象，语义相承';
                } elseif (in_array(self::domainClass($da), ['自然', '人文'], true)
                    && in_array(self::domainClass($db), ['自然', '人文'], true)) {
                    $score += 12;
                    $notes[] = '自然意象与人文意象相配，层次分明';
                } else {
                    $score -= 18;
                    $loss[] = ['reason' => '两字语义跨度较大，意象略显疏离', 'points' => 18];
                    $notes[] = '两字语义跨度较大，意象略显疏离';
                }
            }

            $ta = self::tone($a);
            $tb = self::tone($b);
            if ($ta !== '中' && $tb !== '中' && $ta !== $tb) {
                $score -= 20;
                $loss[] = ['reason' => '柔美字与刚硬字并置，气质不够统一', 'points' => 20];
                $notes[] = '柔美字与刚硬字并置，气质不够统一';
            } elseif ($ta === $tb && $ta !== '中') {
                $score += 10;
                $notes[] = '两字气质一致，风格统一';
            }

            $ga = (string) ($a['gender'] ?? 'u');
            $gb = (string) ($b['gender'] ?? 'u');
            if ($ga !== 'u' && $gb !== 'u' && $ga !== $gb) {
                $score -= 22;
                $loss[] = ['reason' => '两字性别倾向相反，用作名字易生歧义', 'points' => 22];
                $notes[] = '两字性别倾向相反，用作名字易生歧义';
            }
        }

        if (count($nameData) >= 2) {
            $pair = (string) $nameData[0]['char'] . (string) $nameData[1]['char'];
            if (in_array($pair, preg_split('/\s+/u', trim(self::REAL_NAMES)), true)) {
                $score += 12;
                $notes[] = '属现实中的常见用名，搭配经受过实际使用检验';
            }
        }

        foreach ($nameData as $d) {
            if (self::isDated($d)) {
                $score -= 10;
                $loss[] = ['reason' => $d['char'] . '字是上一代高频用字，用于新生儿显旧', 'points' => 10];
                $notes[] = $d['char'] . '字是上一代高频用字，用于新生儿显旧';
            }
        }

        // 与目标性别的一致性：男名整体偏柔、女名整体偏刚各扣一点
        if ($sex === 'm' || $sex === 'f') {
            $want = $sex === 'm' ? '刚' : '柔';
            $toneList = array_map([self::class, 'tone'], $nameData);
            $matching = count(array_filter($toneList, static fn($t) => $t === $want));
            if ($matching === count($nameData)) {
                $score += 10;
                $notes[] = ($sex === 'm' ? '男' : '女') . '名气质统一，指向清晰';
            }
        }

        if (!$notes) {
            $notes[] = '两字搭配自然，读来顺口';
        }
        return ['score' => self::clamp($score), 'note' => implode('；', $notes), 'loss' => $loss];
    }

    /**
     * 独特度：名字用字热度在站内全部组合中的百分位（0–100，越高越常见）。
     * 与「重名查询」使用同一套口径，避免站内两个地方给出不同答案。
     */
    public static function uniquenessPercentile(array $nameData): int
    {
        $chars = NameGenerator::loadChars();
        $freqs = [];
        foreach ($chars as $d) {
            $freqs[] = max(1, (int) ($d['freq'] ?? 1));
        }
        if (!$freqs || !$nameData) {
            return 0;
        }
        sort($freqs);
        $n = count($freqs);

        $product = 1.0;
        $min = 1.0;
        $max = 1.0;
        foreach ($nameData as $d) {
            $f = max(1, (int) ($d['freq'] ?? 1));
            $product *= $f;
            $min *= $freqs[0];
            $max *= $freqs[$n - 1];
        }
        if ($max <= $min) {
            return 0;
        }
        $pos = (log($product) - log($min)) / (log($max) - log($min));
        return (int) round(max(0, min(1, $pos)) * 100);
    }

    /** 独特度维度：常见度越低得分越高，常见度过高（撞名风险大）扣分 */
    public static function scoreUniqueness(array $nameData): array
    {
        $loss = [];
        $common = self::uniquenessPercentile($nameData);
        // 真人起名两头都不走：既避开满街撞名的热门组合，也不会专挑冷僻字。
        // 常见度落在 35 上下最舒服，越往两端越收分。
        // 曲线不对称：冷僻一侧收得更紧——现实中家长极少给孩子用生僻字，
        // 书写、录入与系统兼容成本都高；大热一侧只做温和扣分（梓涵这类名字确实满街都是，但它就是真名）。
        $score = 90 - abs($common - 35) * ($common < 35 ? 0.9 : 0.5);
        $notes = [];
        if ($common < 15) {
            $notes[] = '用字偏冷门（常见度 ' . $common . '），辨识度高但书写与录入需权衡';
        } elseif ($common >= 85) {
            $notes[] = '用字极常见，撞名概率偏高（常见度 ' . $common . '）';
        } elseif ($common >= 60) {
            $notes[] = '用字较为常见（常见度 ' . $common . '），撞名概率中等';
        } else {
            $notes[] = '用字不算拥挤（常见度 ' . $common . '），撞名概率较低';
        }
        $trendy = [];
        foreach ($nameData as $d) {
            if (($d['era'] ?? '') === 'modern') {
                $trendy[] = $d['char'];
            }
        }
        if ($trendy) {
            $score -= 8;
            $loss[] = ['reason' => '含近年高频撞名用字：' . implode('、', $trendy), 'points' => 8];
            $notes[] = '含近年高频撞名用字：' . implode('、', $trendy);
        }
        return ['score' => self::clamp($score), 'note' => implode('；', $notes), 'loss' => $loss];
    }

    private static function clamp(float $v): int
    {
        return (int) round(max(0, min(100, $v)));
    }
}
