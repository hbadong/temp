<?php
/** 汉字详情页（SEO）：属性 + 字义 + 可组合名字，全部由字库数据生成 */
final class CharController
{
    public function show(array $params): void
    {
        $char = $params['char'];
        if (!preg_match('/^[\x{4e00}-\x{9fa5}]$/u', $char)) {
            http_response_code(404);
            view('errors/404', ['title' => '汉字不存在']);
            return;
        }
        $row = Db::one('SELECT * FROM qm_char WHERE `char` = ? AND status = 1', [$char]);
        if (!$row) {
            http_response_code(404);
            view('errors/404', ['title' => '该字暂未收录']);
            return;
        }
        $poem = Db::one('SELECT * FROM qm_poem WHERE `char` = ? LIMIT 1', [$char]);
        // 同五行、性别兼容的搭配字
        $partners = Db::all(
            "SELECT `char`, pinyin, wuxing, meaning FROM qm_char
             WHERE status = 1 AND is_common = 1 AND `char` <> ?
               AND wuxing = ? ORDER BY strokes LIMIT 16",
            [$char, $row['wuxing']]
        );
        $combos = [];
        foreach (array_slice($partners, 0, 8) as $p) {
            $combos[] = $char . $p['char'];
            $combos[] = $p['char'] . $char;
        }

        // 同部首字：部首决定字形结构，也是生肖字根归属的判定依据。
        // 单字页原先只有「同五行」一种横向维度，这里补上字形维度，让字页之间成网。
        $sameRadical = Db::all(
            "SELECT `char`, pinyin, wuxing FROM qm_char
             WHERE status = 1 AND radical_key = ? AND `char` <> ?
             ORDER BY is_common DESC, kangxi_strokes, `char` LIMIT 16",
            [$row['radical_key'], $char]
        );
        // 同康熙笔画字：五格数理由笔画推得，同笔画字互换不改变数理，是选字时最实用的一组替换项。
        $sameStrokes = Db::all(
            "SELECT `char`, pinyin, wuxing FROM qm_char
             WHERE status = 1 AND kangxi_strokes = ? AND `char` <> ?
             ORDER BY is_common DESC, `char` LIMIT 16",
            [$row['kangxi_strokes'], $char]
        );
        // 回链字库分面：单字页是字库的叶子节点，必须能把权重传回枢纽与分面页，
        // 否则 /zidian/ 及各级分面页拿不到入链，成为孤岛。
        $facetLinks = [
            ['label' => '汉字大全', 'url' => '/zidian/'],
            ['label' => $row['wuxing'] . '属性字', 'url' => '/zidian/wuxing/' . rawurlencode($row['wuxing']) . '/'],
            ['label' => $row['radical'] . '部字', 'url' => '/zidian/bushou/' . rawurlencode((string) $row['radical_key']) . '/'],
            ['label' => (int) $row['kangxi_strokes'] . '画字', 'url' => '/zidian/bihua/' . (int) $row['kangxi_strokes'] . '/'],
            ['label' => '用字聚合索引', 'url' => '/zidian/juhe/'],
        ];

        view('char/show', [
            'title'   => $char . '字的起名寓意与含义_' . $char . '字取名有什么意义 · ' . app('name'),
            'desc'    => mb_substr($row['meaning'], 0, 120),
            'row'     => $row,
            'poem'    => $poem,
            'partners'=> $partners,
            'combos'  => array_slice($combos, 0, 12),
            'sameRadical' => $sameRadical,
            'sameStrokes' => $sameStrokes,
            'facetLinks'  => $facetLinks,
            // 单字页是三级内容页（首页 / 汉字大全 / 单字），补上面包屑让层级可被结构化数据表达。
            'breadcrumb'  => ['首页' => '/', '汉字大全' => '/zidian/', $row['char'] => ''],
            // 单字页本质是「字条」，用 DefinedTerm 标注比泛型的 Article 更准确：
            // 搜索引擎能直接识别这是字典里的一条词条，并归入同一个 DefinedTermSet。
            'jsonld'      => [[
                '@context'    => 'https://schema.org',
                '@type'       => 'DefinedTerm',
                'name'        => $row['char'],
                'description' => mb_substr($row['meaning'], 0, 200),
                'termCode'    => $row['char'],
                'inDefinedTermSet' => [
                    '@type' => 'DefinedTermSet',
                    'name'  => '起名字典',
                    'url'   => site_url('zidian/'),
                ],
            ]],
        ]);
    }
}
