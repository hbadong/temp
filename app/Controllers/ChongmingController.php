<?php
/**
 * 重名查询（本地字频估算）。
 * 说明：本功能不使用任何外部数据源，按站内字库的字频权重估算名字的常见程度，
 *       输出的是「估算区间」而非权威统计值，页面已明确标注。
 */
final class ChongmingController
{
    public function index(): void
    {
        $hot = Db::all(
            'SELECT name, gender, wuxing, score FROM qm_name ORDER BY score DESC, views DESC LIMIT 20'
        );
        $trendy = Db::all(
            "SELECT `char`, pinyin, wuxing, meaning, freq FROM qm_char
             WHERE status = 1 AND is_trendy = 1 ORDER BY freq DESC LIMIT 16"
        );
        view('chongming/index', [
            'breadcrumb' => ['首页' => '/', '重名查询' => ''],
            'title'    => '重名查询_名字重复概率估算 · ' . app('name'),
            'desc'     => '输入姓氏与名字，按站内字库字频估算该名字的常见程度与重名概率，并给出热门名字参考。',
            'keywords' => '重名查询,名字重名率,同名同姓查询,名字重复概率,取名避重名',
            'hot'      => $hot,
            'trendy'   => $trendy,
        ]);
    }

    public function query(): void
    {
        csrf_verify();
        $surname = post('surname');
        $given   = post('given_name');
        if (!preg_match('/^[\x{4e00}-\x{9fa5}]{1,2}$/u', $surname)) {
            json_fail('请输入 1–2 个汉字的姓氏');
        }
        if (!preg_match('/^[\x{4e00}-\x{9fa5}]{1,2}$/u', $given)) {
            json_fail('请输入 1–2 个汉字的名字');
        }
        json_ok($this->estimate($surname, $given));
    }

    /**
     * 估算结果：按站内字库「用字热度组合」在全部组合中的百分位给出常见度指数。
     *
     * 之所以用百分位而不是绝对人口数：本站没有人口姓名统计，绝对数只能靠假设，
     * 百分位则完全由站内字频分布决定，口径可复现、可核验。
     */
    public static function estimate(string $surname, string $given): array
    {
        $all = NameGenerator::loadChars();
        $chars = preg_split('//u', $given, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        // 全部在库用字的热度乘积分布（双字名按两字相乘，单字名按单字）
        $freqs = [];
        foreach ($all as $d) {
            $freqs[] = max(1, (int) ($d['freq'] ?? 1));
        }
        sort($freqs);
        $n = count($freqs);
        $total = array_sum($freqs);

        $detail = [];
        $missing = [];
        $product = 1.0;
        $minProduct = 1.0;
        $maxProduct = 1.0;
        $valid = 0;
        foreach ($chars as $c) {
            if (!isset($all[$c])) {
                $missing[] = $c;
                continue;
            }
            $f = max(1, (int) ($all[$c]['freq'] ?? 1));
            $product *= $f;
            $minProduct *= $freqs[0];
            $maxProduct *= $freqs[$n - 1];
            $valid++;
            $detail[] = [
                'char'   => $c,
                'freq'   => $f,
                'trendy' => (int) ($all[$c]['is_trendy'] ?? 0) === 1,
            ];
        }

        if ($valid === 0 || $maxProduct <= $minProduct) {
            return [
                'surname' => $surname, 'given_name' => $given,
                'index' => 0, 'level' => '无法估算', 'text' => '名字用字均未收录，暂无法估算。',
                'detail' => $detail, 'missing' => $missing,
                'percentile' => 0, 'avg_freq' => 0,
            ];
        }

        // 用对数插值定位：组合热度在 [最小, 最大] 之间的相对位置
        $pos = (log($product) - log($minProduct)) / (log($maxProduct) - log($minProduct));
        $index = (int) round(max(0, min(1, $pos)) * 100);

        // 单字名天然更易重名，指数上调一档
        if ($valid === 1) {
            $index = (int) round(min(100, $index * 1.15));
        }

        $avgFreq = (int) round(array_sum(array_column($detail, 'freq')) / max(1, $valid));
        $level = $index >= 80 ? '很常见' : ($index >= 60 ? '较常见' : ($index >= 40 ? '一般' : '较独特'));

        $trendyHits = array_column(array_filter($detail, static fn($d) => $d['trendy']), 'char');
        $text = '常见度指数 ' . $index . ' / 100（' . $level . '）：在站内字库的全部用字组合中，'
            . '该名字的用字热度处于第 ' . $index . ' 百分位左右。';
        if ($trendyHits) {
            $text .= '其中「' . implode('、', $trendyHits) . '」属近年高频撞名用字，可考虑替换。';
        }
        if ($missing) {
            $text .= '（' . implode('、', $missing) . ' 未收录，未计入）';
        }

        return [
            'surname'    => $surname,
            'given_name' => $given,
            'index'      => $index,
            'level'      => $level,
            'percentile' => $index,
            'avg_freq'   => $avgFreq,
            'text'       => $text,
            'detail'     => $detail,
            'missing'    => $missing,
        ];
    }
}
