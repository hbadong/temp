<?php
/** 名字详情页 / 名字大全列表页 / 姓氏页（SEO 落地页，数据来自预生成的 qm_name） */
final class NameController
{
    private const PER_PAGE = 40;

    /** 名字大全列表页：按性别 / 五行 / 首字筛选 */
    public function index(): void
    {
        $gender = get_param('g');
        $wuxing = get_param('wx');
        $first  = get_param('f');
        $page   = max(1, (int) get_param('p', '1'));

        $where = ['1=1'];
        $args  = [];
        if (in_array($gender, ['m', 'f', 'u'], true)) {
            $where[] = 'gender = ?';
            $args[]  = $gender;
        }
        if (in_array($wuxing, ['金', '木', '水', '火', '土'], true)) {
            $where[] = 'wuxing LIKE ?';
            $args[]  = '%' . $wuxing . '%';
        }
        if ($first !== '' && preg_match('/^[\x{4e00}-\x{9fa5}]$/u', $first)) {
            $where[] = 'name LIKE ?';
            $args[]  = $first . '%';
        }
        $sql = implode(' AND ', $where);

        $total = (int) Db::value("SELECT COUNT(*) FROM qm_name WHERE {$sql}", $args);
        $rows = Db::all(
            "SELECT id, name, pinyin, wuxing, score, culture, metaphysics, gender FROM qm_name
             WHERE {$sql} ORDER BY score DESC, id ASC LIMIT " . self::PER_PAGE . " OFFSET " . (($page - 1) * self::PER_PAGE),
            $args
        );

        $parts = [];
        if ($gender !== '') { $parts[] = ['m' => '男孩', 'f' => '女孩', 'u' => '中性'][$gender] ?? ''; }
        if ($wuxing !== '') { $parts[] = $wuxing . '属性'; }
        if ($first !== '')  { $parts[] = $first . '字开头'; }
        $label = $parts ? implode('', $parts) : '高分';

        $h1 = $label . '名字大全';
        $faq = TaxonomyController::faqFor($h1, 'name', $total);
        page_guard($total, self::PER_PAGE);
        view('name/index', [
            'h1'       => $h1,
            'faq'      => $faq,
            'jsonld'   => TaxonomyController::schemaFor($h1, '按' . $label . '维度整理的名字大全。', $faq),
            'title'    => $label . '名字大全_' . $label . '宝宝名字推荐 · ' . app('name'),
            'desc'     => '按' . $label . '维度整理的名字大全，每个名字给出音韵、字义、搭配、独特、五行、五格、生肖、字形八维评分与命理分、文化分双分参考。',
            'keywords' => $label . '名字大全,' . $label . '宝宝名字,' . $label . '起名,好听的名字推荐',
            'rows'     => $rows,
            'total'    => $total,
            'page'     => $page,
            'per'      => self::PER_PAGE,
            'gender'   => $gender,
            'wuxing'   => $wuxing,
            'first'    => $first,
            'label'    => $label,
            'breadcrumb' => ['首页' => '/', '名字大全' => '/mingzi/'],
        ]);
    }

    /** 姓氏页：姓氏源流 + 该姓高分名字 */
    public function surname(array $params): void
    {
        $surname = rawurldecode((string) $params['surname']);
        if (!preg_match('/^[\x{4e00}-\x{9fa5}]{1,2}$/u', $surname)) {
            http_response_code(404);
            view('errors/404', ['title' => '姓氏不存在']);
            return;
        }
        $row = Db::one('SELECT * FROM qm_surname WHERE surname = ?', [$surname]);
        $names = Db::all(
            'SELECT id, name, pinyin, wuxing, score, gender FROM qm_name
             WHERE surname = ? ORDER BY score DESC LIMIT 40',
            [$surname]
        );
        if (!$row && !$names) {
            http_response_code(404);
            view('errors/404', ['title' => '姓氏不存在']);
            return;
        }
        $pinyin = $row['pinyin'] ?? '';
        // 分维度入口：把该姓的 19 个三级分面页（男宝/女宝 + 5 五行 + 12 生肖）挂到姓氏页上。
        // 此前姓氏页只链「生成名字 / 高分名字 / 其他姓氏」，三级分面页没有任何站内入口，
        // 从首页出发完全走不到（只能靠 sitemap 被发现），形成 2413 页的闭环。
        $facets = [];
        foreach (['男宝', '女宝'] as $g) {
            $facets[] = ['label' => $surname . '姓' . $g . '名字',
                'url' => '/xingshi/' . rawurlencode($surname) . '/' . rawurlencode($g) . '/'];
        }
        foreach (TaxonomyController::WUXING as $w) {
            $facets[] = ['label' => $surname . '姓补' . $w . '名字',
                'url' => '/xingshi/' . rawurlencode($surname) . '/' . rawurlencode($w . '行') . '/'];
        }
        foreach (TaxonomyController::SHENGXIAO as $s) {
            $facets[] = ['label' => $surname . '姓属' . $s . '名字',
                'url' => '/xingshi/' . rawurlencode($surname) . '/属' . rawurlencode($s) . '/'];
        }
        // 视图层不应直接查库（视图里查库既破坏分层，也让这段查询无法被复用或缓存）。
        $otherSurnames = Db::all('SELECT surname FROM qm_surname ORDER BY id LIMIT 60');

        view('name/surname', [
            'title'    => $surname . '姓宝宝起名_' . $surname . '姓名字推荐与源流 · ' . app('name'),
            'desc'     => $surname . '姓（' . $pinyin . '）起名参考：姓氏笔画、源流说明，以及按八维评分排序的' . $surname . '姓高分名字。',
            'keywords' => $surname . '姓起名,' . $surname . '姓宝宝名字,' . $surname . '姓名字大全,' . $surname . '姓怎么取名',
            'row'      => $row,
            'surname'  => $surname,
            'names'    => $names,
            'facets'   => $facets,
            'otherSurnames' => $otherSurnames,
            'breadcrumb' => ['首页' => '/', '姓氏大全' => '/xingshi/', $surname . '姓' => ''],
            'faq'      => $faq = [[
                'q' => $surname . '姓怎么起名？',
                'a' => $surname . '姓起名时需先按康熙笔画（' . ($row['strokes'] ?? '') . '）确定天格，再结合生辰八字的喜用五行筛选名字用字；'
                    . '本站对每个名字给出音韵、字义、搭配、独特、五行、五格、生肖、字形八维评分，并区分「命理分」与「文化分」，便于逐项核对。',
            ], [
                'q' => $surname . '姓的名字，笔画和五格要怎么看？',
                'a' => '五格数理由姓氏笔画与名字笔画推得，沿用康熙字典口径（艹按 6 画、氵按 4 画、钅按 8 画等）。'
                    . '同一个名字换一个姓氏，天格、人格、地格都会变，所以五格必须结合具体姓氏看。',
            ], [
                'q' => '这里的名字可以直接用吗？',
                'a' => '可以作为候选参考。所有评分都是站内规则模型算出来的，属民俗文化参考，不构成命理结论；'
                    . '定名前建议再确认读音、谐音与日常书写是否顺手。',
            ]],
            'jsonld'   => TaxonomyController::schemaFor(
                $surname . '姓宝宝起名',
                $surname . '姓起名参考：姓氏笔画、源流说明与高分名字推荐。',
                $faq
            ),
        ]);
    }

    /**
     * /xingshi/{surname}/{facet}/ ：姓氏 × 性别 / 生肖 / 五行 的组合分面
     *
     * 「李姓男孩名字」「李姓属龙名字」「李姓缺木名字」这类词把两个维度叠在一起，
     * 搜索意图比单看姓氏或单看生肖都更明确，长尾更细、竞争更低。
     * 三个分面各自有独立的筛选依据，不是同一批名字换个标题。
     */
    public function surnameFacet(array $params): void
    {
        $surname = rawurldecode((string) ($params['surname'] ?? ''));
        $facet = rawurldecode((string) ($params['facet'] ?? ''));
        if (!preg_match('/^[\x{4e00}-\x{9fa5}]{1,2}$/u', $surname)) {
            http_response_code(404);
            view('errors/404', ['title' => '姓氏不存在']);
            return;
        }
        $row = Db::one('SELECT * FROM qm_surname WHERE surname = ?', [$surname]);
        if (!$row) {
            http_response_code(404);
            view('errors/404', ['title' => '姓氏不存在']);
            return;
        }

        $kind = '';
        $label = '';
        $leadExtra = '';
        $sx = '';
        $wx = '';
        $gender = '';
        if ($facet === '男宝' || $facet === '女宝') {
            $kind = 'gender';
            $gender = $facet === '男宝' ? 'm' : 'f';
            $label = $surname . '姓' . $facet . '名字';
            $leadExtra = $facet === '男宝'
                ? '男名用字偏刚健，但刚健不等于生僻或拗口，读音顺口、书写不繁仍是底线。'
                : '女名用字偏柔美，柔美不等于一味用花草字，字义清爽往往比字形好看更耐看。';
        } elseif (preg_match('/^属([\x{4e00}-\x{9fa5}])$/u', $facet, $m)
            && in_array($m[1], TaxonomyController::SHENGXIAO, true)) {
            $kind = 'shengxiao';
            $sx = $m[1];
            $label = $surname . '姓属' . $sx . '名字';
            $roots = NameScorer::shengxiaoRoots($sx);
            $leadExtra = '属' . $sx . '的宜用字根为' . implode('、', $roots['yi'])
                . '，忌用字根为' . implode('、', $roots['ji'])
                . '。下方只列出含宜用字根的' . $surname . '姓名字，字根喜忌属民间约定，仅作参考。';
        } elseif (preg_match('/^([金木水火土])行$/u', $facet, $m)) {
            $kind = 'wuxing';
            $wx = $m[1];
            $label = $surname . '姓补' . $wx . '名字';
            $leadExtra = '名字中至少有一个字属' . $wx . '，用于八字喜' . $wx . '或需要补' . $wx . '的情况。'
                . '五行取的是字的部首本义归类，同一字在不同流派下可能归属不同，此处为站内单一自洽口径。';
        } else {
            http_response_code(404);
            view('errors/404', ['title' => '分面不存在']);
            return;
        }

        $where = 'surname = ?';
        $args = [$surname];
        if ($gender !== '') {
            $where .= ' AND gender = ?';
            $args[] = $gender;
        }
        if ($wx !== '') {
            $where .= ' AND wuxing LIKE ?';
            $args[] = '%' . $wx . '%';
        }
        $all = Db::all(
            'SELECT id, name, pinyin, wuxing, score, culture, metaphysics, gender
             FROM qm_name WHERE ' . $where . ' ORDER BY score DESC, id ASC',
            $args
        );
        // 生肖分面按字根过滤，字库没有逐字喜忌字段，只能按宜用字集合比对
        if ($kind === 'shengxiao') {
            $yiSet = [];
            foreach (Db::all(
                'SELECT `char` FROM qm_char WHERE status = 1 AND radical_key IN ('
                . implode(',', array_fill(0, count(NameScorer::shengxiaoRoots($sx)['yi']), '?')) . ')',
                NameScorer::shengxiaoRoots($sx)['yi']
            ) as $c) {
                $yiSet[$c['char']] = true;
            }
            $all = array_values(array_filter($all, static function ($r) use ($yiSet) {
                foreach (preg_split('//u', (string) $r['name'], -1, PREG_SPLIT_NO_EMPTY) ?: [] as $ch) {
                    if (isset($yiSet[$ch])) {
                        return true;
                    }
                }
                return false;
            }));
        }

        $total = count($all);
        $page = page_no();
        $slice = array_slice($all, ($page - 1) * TaxonomyController::PER_PAGE, TaxonomyController::PER_PAGE);
        $base = '/xingshi/' . rawurlencode($surname) . '/' . rawurlencode($facet) . '/';
        $h1 = $label;
        // 2414 个 facet 页原来共用一句模板 lead。补上该分面的筛选口径：
        // 一来页面之间有了实质差异，二来把「怎么筛的」说清楚，与全站口径公开的做法一致。
        $facetNote = '';
        if ($facet === '男宝' || $facet === '女宝') {
            $facetNote = '「' . $facet . '」按字库中每个字的性别倾向筛选：偏男名、偏女名与中性字分开统计，中性字两栏都收。';
        } elseif (preg_match('/^属([\x{4e00}-\x{9fa5}])$/u', $facet, $__m)) {
            $facetNote = '「' . $facet . '」按生肖宜用字根筛选，字根表采用通行的一套，不同流派可能略有出入。';
        } elseif (preg_match('/^([金木水火土])行$/u', $facet, $__m)) {
            $facetNote = '「' . $facet . '」按字库的五行属性筛选，五行按字形部首判定法赋值，全站统一口径。';
        }
        $lead = $surname . '姓（' . ($row['pinyin'] ?? '') . '）' . $facet . '名字参考。' . $leadExtra . $facetNote;

        $faq = [
            ['q' => $surname . '姓' . $facet . '名字有多少个？', 'a' => '站内共 ' . $total . ' 个符合条件的名字，按综合评分排序，'
                . '每个名字可点进详情查看音韵、字义、搭配、独特、五行、五格、生肖、字形八维评分明细。'],
            ['q' => $surname . '姓起名要注意什么？', 'a' => $surname . '姓按康熙笔画为' . (int) ($row['strokes'] ?? 0)
                . '画，天格由此确定。同一个名字换一个姓氏，天格、人格、地格都会变，所以五格必须结合具体姓氏看。'],
            ['q' => '这些名字可以直接用吗？', 'a' => '可以作为候选参考。所有评分都由站内规则模型算出，属民俗文化参考，不构成命理结论；'
                . '定名前建议再确认读音、谐音与日常书写是否顺手。'],
        ];

        $rel = [];
        foreach (['男宝', '女宝'] as $g) {
            $rel[] = ['label' => $surname . '姓' . $g, 'url' => '/xingshi/' . rawurlencode($surname) . '/' . rawurlencode($g) . '/'];
        }
        foreach (TaxonomyController::WUXING as $w) {
            $rel[] = ['label' => $surname . '姓补' . $w, 'url' => '/xingshi/' . rawurlencode($surname) . '/' . rawurlencode($w . '行') . '/'];
        }
        foreach (TaxonomyController::SHENGXIAO as $s) {
            $rel[] = ['label' => $surname . '姓属' . $s, 'url' => '/xingshi/' . rawurlencode($surname) . '/属' . rawurlencode($s) . '/'];
        }
        $rel[] = ['label' => $surname . '姓起名总览', 'url' => '/xingshi/' . rawurlencode($surname) . '/'];
        $rel[] = ['label' => '姓氏大全', 'url' => '/xingshi/'];

        page_guard($total, TaxonomyController::PER_PAGE);
        view('taxonomy/list', [
            'title'    => $h1 . '_' . $surname . '姓' . $facet . '取名推荐 · ' . app('name'),
            'desc'     => $surname . '姓' . $facet . '名字推荐，共 ' . $total . ' 个，按八维评分排序，含拼音、五行与命理分、文化分双分参考。',
            'keywords' => $surname . '姓' . $facet . ',' . $h1 . ',' . $surname . '姓名字大全,' . $facet . '取名',
            'h1'         => $h1,
            'lead'       => $lead,
            'kind'       => 'name',
            'rows'       => $slice,
            'total'      => $total,
            'page'       => $page,
            'per'        => TaxonomyController::PER_PAGE,
            'base_url'   => $base,
            'faq'        => $faq,
            'jsonld'     => TaxonomyController::schemaFor($h1, $lead, $faq),
            'related'    => $rel,
            'breadcrumb' => ['首页' => '/', '姓氏大全' => '/xingshi/', $surname . '姓' => '/xingshi/' . rawurlencode($surname) . '/', $facet => ''],
        ]);
    }

    public function show(array $params): void
    {
        $id = (int) $params['id'];
        $row = Db::one('SELECT * FROM qm_name WHERE id = ?', [$id]);
        if (!$row) {
            http_response_code(404);
            view('errors/404', ['title' => '名字不存在']);
            return;
        }
        // 浏览计数走缓冲合并，避免每次浏览都在网络盘上做一次写事务
        view_bump('qm_name', $id);
        // 相关名字：按「同姓 / 含同一个字 / 同五行」三个语义维度取，而不是「同性别分数最高的固定 12 个」。
        // 旧写法会让同性别所有名字页输出完全相同的 12 条推荐，锚文本在站内高度重复；
        // 按维度取则每页的相关项都不同，锚文本自然分散。
        $nameChars = preg_split('//u', (string) $row['name'], -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $relBlocks = [];
        // 跨块去重：同一页里一个名字只出现一次，避免「同姓」与「含同一个字」两块高度重叠。
        $seenIds = [$id => true];
        $pick = static function (array $rows) use (&$seenIds): array {
            $out = [];
            foreach ($rows as $r) {
                $rid = (int) $r['id'];
                if (isset($seenIds[$rid])) {
                    continue;
                }
                $seenIds[$rid] = true;
                $out[] = $r;
                if (count($out) >= 8) {
                    break;
                }
            }
            return $out;
        };

        if (!empty($row['surname'])) {
            $rows = Db::all(
                'SELECT id, name, wuxing, score FROM qm_name
                 WHERE id <> ? AND surname = ? ORDER BY score DESC, id ASC LIMIT 40',
                [$id, $row['surname']]
            );
            $rows = $pick($rows);
            if ($rows) {
                $relBlocks[] = [
                    'title' => $row['surname'] . '姓的其他名字',
                    'lead'  => '同一个姓氏下五格数理起点相同，可直接横向比较。',
                    'rows'  => $rows,
                ];
            }
        }

        foreach ($nameChars as $ch) {
            $rows = Db::all(
                'SELECT id, name, wuxing, score FROM qm_name
                 WHERE id <> ? AND name LIKE ? ORDER BY score DESC, id ASC LIMIT 40',
                [$id, '%' . $ch . '%']
            );
            $rows = $pick($rows);
            if ($rows) {
                $relBlocks[] = [
                    'title' => '含「' . $ch . '」字的名字',
                    'lead'  => '与「' . (string) $row['name'] . '」共用「' . $ch . '」字，换一个字即可调整读音与字义。',
                    'rows'  => $rows,
                ];
            }
        }

        // qm_name.wuxing 是各字五行直接拼接（如「水金」），无分隔符，取首字的五行做同五行推荐。
        // 同一个五行下的名字池有数千条，若固定取「分数最高的 8 个」，全站每一页都会链向同一批名字，
        // 锚文本高度集中。这里按当前 id 派生一个稳定偏移，让不同名字页推荐不同切片，
        // 同一页多次访问结果不变（可缓存、可复现）。
        if (!empty($row['wuxing'])) {
            $wx = mb_substr((string) $row['wuxing'], 0, 1);
            if (in_array($wx, TaxonomyController::WUXING, true)) {
                $offset = ($id * 7) % 160;
                $rows = Db::all(
                    'SELECT id, name, wuxing, score FROM qm_name
                     WHERE id <> ? AND wuxing LIKE ? ORDER BY score DESC, id ASC LIMIT 40 OFFSET ' . $offset,
                    [$id, '%' . $wx . '%']
                );
                $rows = $pick($rows);
                if ($rows) {
                    $relBlocks[] = [
                        'title' => '五行含' . $wx . '的名字',
                        'lead'  => '名字用字中含五行属' . $wx . '的字，补' . $wx . '时可整体替换而不改变五行口径。',
                        'rows'  => $rows,
                    ];
                }
            }
        }

        // desc 必须带上全名：summary 只描述「名」的释义、不含姓氏，
        // 同名不同姓的页面（如「呼延坤哲」与「李坤哲」）会输出一模一样的 description。
        $nameDesc = $row['name'] . '：' . mb_substr(strip_tags((string) $row['summary']), 0, 110);

        view('name/show', [
            'title'   => $row['name'] . '是什么意思_' . $row['name'] . '的寓意与打分 · ' . app('name'),
            'desc'    => $nameDesc,
            'keywords' => $row['name'] . '寓意,' . $row['name'] . '什么意思,' . $row['name'] . '名字打分,'
                          . $row['name'] . '五行',
            'row'     => $row,
            'relBlocks' => $relBlocks,
            'breadcrumb' => ['首页' => '/', '名字大全' => '/mingzi/', $row['name'] => ''],
            'jsonld'  => [[
                '@context'    => 'https://schema.org',
                '@type'       => 'Article',
                'headline'    => $row['name'] . '的寓意与综合评分',
                'description' => $nameDesc,
                'about'       => ['@type' => 'Thing', 'name' => $row['name']],
            ]],
        ]);
    }
}
