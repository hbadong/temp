<?php
/**
 * 名字生成器。
 * 全部基于本地字库与规则计算，不调用任何外部服务，结果可复现。
 * 流程：候选池筛选 → 组合 → 八维打分 → 排序取前 N。
 */
final class NameGenerator
{
    private static ?array $charMap = null;
    private static ?array $poemMap = null;
    private static ?array $surnameMap = null;

    /** 载入字库（一次性，进程内缓存） */
    public static function loadChars(): array
    {
        if (self::$charMap !== null) {
            return self::$charMap;
        }
        $rows = Db::all("SELECT * FROM qm_char WHERE status = 1 ORDER BY `char`");
        $map = [];
        foreach ($rows as $r) {
            $map[$r['char']] = $r;
        }
        self::$charMap = $map;
        return $map;
    }

    public static function loadPoems(): array
    {
        if (self::$poemMap !== null) {
            return self::$poemMap;
        }
        $rows = Db::all("SELECT `char`, line, source, author FROM qm_poem");
        $map = [];
        foreach ($rows as $r) {
            $map[$r['char']] = $r;
        }
        self::$poemMap = $map;
        return $map;
    }

    /** 载入姓氏笔画表 */
    public static function loadSurnames(): array
    {
        if (self::$surnameMap !== null) {
            return self::$surnameMap;
        }
        $map = [];
        foreach (Db::all('SELECT surname, pinyin, type, strokes FROM qm_surname') as $r) {
            $map[$r['surname']] = $r;
        }
        self::$surnameMap = $map;
        return $map;
    }

    /**
     * 解析姓氏：优先取字库中的字，其次取姓氏笔画表。
     * 返回 [行数据列表, 康熙笔画列表, 笔画是否齐全]。
     * 复姓按两字分别取笔画（姓氏表用「a,b」存储）。
     */
    public static function surnameData(string $surname): array
    {
        $all = self::loadChars();
        $table = self::loadSurnames();
        $chars = preg_split('//u', $surname, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        // 复姓整体命中时按位拆出笔画
        $compoundStrokes = null;
        if (count($chars) === 2 && isset($table[$surname]) && (int) $table[$surname]['type'] === 2) {
            $compoundStrokes = array_map('intval', explode(',', $table[$surname]['strokes']));
        }

        $rows = [];
        $strokes = [];
        $complete = true;
        foreach ($chars as $i => $c) {
            if (isset($all[$c])) {
                $rows[] = $all[$c];
                $strokes[] = (int) $all[$c]['kangxi_strokes'];
                continue;
            }
            if ($compoundStrokes !== null && isset($compoundStrokes[$i])) {
                $rows[] = self::placeholder($c, $table[$surname]['pinyin'], $compoundStrokes[$i]);
                $strokes[] = $compoundStrokes[$i];
                continue;
            }
            if (isset($table[$c])) {
                $st = (int) $table[$c]['strokes'];
                $rows[] = self::placeholder($c, $table[$c]['pinyin'], $st);
                $strokes[] = $st;
                continue;
            }
            $complete = false;
            $rows[] = self::placeholder($c, '', 0);
            $strokes[] = 0;
        }
        return [$rows, $strokes, $complete];
    }

    /** 构造占位行：用于姓氏表或用户指定的字，字段缺失时显式留空而非估算 */
    public static function placeholder(string $char, string $pinyin = '', int $strokes = 0): array
    {
        return [
            'char' => $char, 'pinyin' => $pinyin, 'strokes' => $strokes,
            'kangxi_strokes' => $strokes, 'wuxing' => '', 'radical' => '',
            'radical_key' => '', 'gender' => 'u', 'is_common' => 1,
            'meaning' => '', 'status' => 1,
        ];
    }

    /**
     * @param array{surname:string,sex?:string,length?:int,fixed?:array,limit?:int,exclude?:array,bazi:array} $opt
     * @return array<int,array<string,mixed>>
     */
    public static function generate(array $opt): array
    {
        $surname = trim((string) ($opt['surname'] ?? ''));
        if ($surname === '' || !preg_match('/^[\x{4e00}-\x{9fa5}]{1,2}$/u', $surname)) {
            throw new InvalidArgumentException('请输入 1–2 个汉字的姓氏');
        }
        $sex    = in_array($opt['sex'] ?? 'u', ['m', 'f', 'u'], true) ? $opt['sex'] : 'u';
        $length = (int) ($opt['length'] ?? 2);
        $length = $length === 1 ? 1 : 2;
        $limit  = max(1, min(500, (int) ($opt['limit'] ?? 100)));
        $fixed  = array_values(array_filter((array) ($opt['fixed'] ?? []), static fn($c) => $c !== ''));
        $exclude = (array) ($opt['exclude'] ?? []);
        $avoidTrendy = (bool) ($opt['avoid_trendy'] ?? false);
        $bazi   = (array) ($opt['bazi'] ?? []);
        $xiyong = $bazi['strength']['xiyong'] ?? [];

        $all    = self::loadChars();
        $poems  = self::loadPoems();
        $surChars = preg_split('//u', $surname, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        [$surData, $surStrokes, $surComplete] = self::surnameData($surname);

        // 候选池：性别匹配 + 未被排除 + 不与姓氏重字
        $pool = [];
        foreach ($all as $c => $d) {
            if ((int) $d['is_common'] !== 1) {
                continue;
            }
            if (in_array($c, $exclude, true) || in_array($c, $surChars, true)) {
                continue;
            }
            // 避开网红字（梓/涵/萱/诺 一类高频撞名用字）
            if ($avoidTrendy && ($d['era'] ?? '') === 'modern') {
                continue;
            }
            if ($sex === 'm' && $d['gender'] === 'f') {
                continue;
            }
            if ($sex === 'f' && $d['gender'] === 'm') {
                continue;
            }
            if (in_array($c, $fixed, true)) {
                continue;
            }
            $pool[] = $d;
        }
        // 忌神字直接不进池（补忌神反损命局），可显著缩小组合规模
        $jishen = $bazi['strength']['ji'] ?? ($bazi['strength']['jishen'] ?? []);
        if ($jishen) {
            $pool = array_values(array_filter($pool, static fn($d) => !in_array($d['wuxing'], $jishen, true)));
        }

        // 喜用五行优先，其余随后；池上限用于控制组合规模
        usort($pool, static function ($a, $b) use ($xiyong) {
            $pa = in_array($a['wuxing'], $xiyong, true) ? 0 : 1;
            $pb = in_array($b['wuxing'], $xiyong, true) ? 0 : 1;
            return $pa === $pb ? strcmp($a['char'], $b['char']) : $pa <=> $pb;
        });
        // 池上限：喜用字全保留，其余按上限补齐，控制组合规模（组合数为池大小的平方）
        $poolCap = max(60, min(200, (int) ($opt['pool_cap'] ?? 140)));
        $pool = array_slice($pool, 0, $poolCap);

        // 固定字数据：字库未收录时用占位行（笔画记为 0，五格整体不计算）
        $fixedData = [];
        $fixedComplete = true;
        foreach ($fixed as $c) {
            if (isset($all[$c])) {
                $fixedData[] = $all[$c];
            } else {
                $fixedData[] = self::placeholder($c);
                $fixedComplete = false;
            }
        }

        $candidates = [];
        if (count($fixedData) >= $length) {
            $candidates[] = array_slice($fixedData, 0, $length);
        } elseif (count($fixedData) === 1 && $length === 2) {
            foreach ($pool as $d) {
                $candidates[] = [$fixedData[0], $d];
                $candidates[] = [$d, $fixedData[0]];
            }
        } elseif ($length === 1) {
            foreach ($pool as $d) {
                $candidates[] = [$d];
            }
        } else {
            foreach ($pool as $a) {
                foreach ($pool as $b) {
                    if ($a['char'] === $b['char']) {
                        continue;
                    }
                    $candidates[] = [$a, $b];
                }
            }
        }

        $results = [];
        $seen = [];
        foreach ($candidates as $chars) {
            $name = implode('', array_map(static fn($d) => $d['char'], $chars));
            if (isset($seen[$name])) {
                continue;
            }
            $seen[$name] = true;

            $nameStrokes = array_map(static fn($d) => (int) $d['kangxi_strokes'], $chars);
            $wuge = ($surComplete && $fixedComplete && !in_array(0, $nameStrokes, true))
                ? Kangxi::wuge($surStrokes, $nameStrokes)
                : null;
            $namePoems = [];
            foreach ($chars as $d) {
                if (isset($poems[$d['char']])) {
                    $namePoems[$d['char']] = $poems[$d['char']];
                }
            }
            $score = NameScorer::score(
                $surData,
                $chars,
                $wuge,
                $bazi,
                $namePoems,
                $sex
            );

            $results[] = [
                'name'    => $name,
                'pinyin'  => implode(' ', array_map(static fn($d) => $d['pinyin'], $chars)),
                'wuxing'  => implode('', array_map(static fn($d) => $d['wuxing'], $chars)),
                'chars'   => array_map(static fn($d) => [
                    'char'      => $d['char'],
                    'pinyin'    => $d['pinyin'],
                    'wuxing'    => $d['wuxing'],
                    'strokes'   => (int) $d['kangxi_strokes'],
                    'meaning'   => $d['meaning'],
                    'radical'   => $d['radical'] ?? '',
                    'imagery'   => $d['imagery'] ?? '',
                    'structure' => $d['structure'] ?? '',
                    'era'       => $d['era'] ?? 'classic',
                ], $chars),
                'score'   => $score['total'],
                'culture' => $score['culture'],
                'metaphysics' => $score['metaphysics'],
                'dims'    => $score['dims'],
                'tags'    => $score['tags'],
                'wuge'    => $wuge,
                'poems'   => $namePoems,
                'summary' => self::summary($chars, $namePoems),
            ];
        }

        usort($results, static function ($a, $b) {
            if ($b['score'] !== $a['score']) {
                return $b['score'] <=> $a['score'];
            }
            $cnt = static fn(array $n): int => count(array_filter($n['chars'], static fn($c) => ($c['era'] ?? '') === 'modern'));
            $ta = $cnt($a);
            $tb = $cnt($b);
            return $ta <=> $tb;
        });

        // 同字异序（如「泉浩」与「浩泉」）视为同一组合，仅保留得分较高者
        $byKey = [];
        foreach ($results as $r) {
            $key = self::charKey($r['name']);
            if (!isset($byKey[$key])) {
                $byKey[$key] = $r;
            }
        }

        // 多样性挑选可能把高分的「补位」项放到末尾，这里统一再按总分降序，保证结果有序
        $picked = self::diversify(array_values($byKey), $limit);
        usort($picked, static fn($a, $b) => $b['score'] <=> $a['score']);
        return $picked;
    }

    /** 名字的字集合指纹（与顺序无关） */
    private static function charKey(string $name): string
    {
        $chars = preg_split('//u', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        sort($chars);
        return implode('', $chars);
    }

    /**
     * 多样性挑选：限制同一首字、同一五行组合的出现次数，
     * 避免结果页被少数几个字或单一五行堆满；名额不足时再放宽补齐。
     */
    private static function diversify(array $results, int $limit): array
    {
        $picked = [];
        $firstCount = [];
        $wxCount = [];
        $maxFirst = max(2, (int) ceil($limit / 10));
        $maxWx = max(3, (int) ceil($limit / 8));

        foreach ($results as $r) {
            if (count($picked) >= $limit) {
                break;
            }
            $first = mb_substr($r['name'], 0, 1);
            $wx = $r['wuxing'];
            if (($firstCount[$first] ?? 0) >= $maxFirst) {
                continue;
            }
            if (($wxCount[$wx] ?? 0) >= $maxWx) {
                continue;
            }
            $picked[] = $r;
            $firstCount[$first] = ($firstCount[$first] ?? 0) + 1;
            $wxCount[$wx] = ($wxCount[$wx] ?? 0) + 1;
        }

        if (count($picked) < $limit) {
            $have = [];
            foreach ($picked as $p) {
                $have[$p['name']] = true;
            }
            // 补位时放宽一倍限额（而非完全取消），避免结果被少数几个字堆满
            foreach ($results as $r) {
                if (count($picked) >= $limit) {
                    break;
                }
                if (isset($have[$r['name']])) {
                    continue;
                }
                $first = mb_substr($r['name'], 0, 1);
                $wx = $r['wuxing'];
                if (($firstCount[$first] ?? 0) >= $maxFirst * 2) {
                    continue;
                }
                if (($wxCount[$wx] ?? 0) >= $maxWx * 2) {
                    continue;
                }
                $picked[] = $r;
                $have[$r['name']] = true;
                $firstCount[$first] = ($firstCount[$first] ?? 0) + 1;
                $wxCount[$wx] = ($wxCount[$wx] ?? 0) + 1;
            }
        }
        return $picked;
    }

    /** 由字库释义拼装名字寓意（不使用生成式文案，避免出现无法核实的表述） */
    public static function summary(array $chars, array $poems): string
    {
        $parts = [];
        foreach ($chars as $d) {
            $parts[] = '「' . $d['char'] . '」' . $d['meaning'];
        }
        $s = implode('；', $parts) . '。';
        foreach ($poems as $p) {
            $s .= '可取意于' . $p['source'] . '「' . $p['line'] . '」。';
        }
        return $s;
    }
}
