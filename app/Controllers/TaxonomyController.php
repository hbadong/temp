<?php
/**
 * SEO 矩阵栏目页。
 *
 * 对标市面起名网站的信息架构，把站内结构化数据拆成「可被搜索引擎独立收录」的落地页：
 *   汉字大全 /zidian/ + 五行、部首、笔画、拼音四个分面
 *   姓氏大全 /xingshi/
 *   诗词起名 /shici/ + 按出处分类
 *   生肖起名 /shengxiao/{生肖}/
 *   五行起名 /wuxing/{五行}/
 *   名字榜单 /paihang/
 * 每个列表页都带独立 title/desc、导语、内链区块与分页，形成互链矩阵而非孤岛。
 */
final class TaxonomyController
{
    public const WUXING = ['金', '木', '水', '火', '土'];
    public const SHENGXIAO = ['鼠', '牛', '虎', '兔', '龙', '蛇', '马', '羊', '猴', '鸡', '狗', '猪'];
    public const POEM_CATS = ['诗经', '楚辞', '唐诗', '宋词', '诸子百家', '乐府古诗'];
    /** 字形结构（字典分面之一，与 qm_char.structure 对应） */
    public const JIEGOU = ['左右', '上下', '独体', '品字', '包围'];
    /** 语义域（与 qm_char.semantic 对应，共 15 域） */
    public const SEMANTIC = ['草木', '天象', '水文', '山石', '玉石', '金器', '织物', '舟车',
        '才学', '德行', '姿容', '宫室', '人伦', '器物', '时令'];
    /** 意象大类（与 qm_char.imagery 对应） */
    public const IMAGERY = ['自然', '品格', '器物'];
    /** 气质（与 qm_char.tone 对应） */
    public const TONE = ['柔', '刚', '中'];
    /** 用字年代（与 qm_char.era 对应） */
    public const ERA = ['classic' => '经典常用', 'modern' => '当代流行', 'dated' => '上一代高频'];
    /** 性别倾向（与 qm_char.gender 对应） */
    public const GENDER_FACET = ['m' => '男孩用字', 'f' => '女孩用字', 'u' => '男女通用字'];

    /**
     * 年份层覆盖范围：往前 2 年、往后 10 年。
     * 「2026年宝宝取名」这类词每年都有稳定搜索量，且逐年滚动，
     * 所以按年份切一层 URL，并在页内挂出该年生肖的宜忌字根。
     */
    public const YEARS = [2024, 2025, 2026, 2027, 2028, 2029, 2030, 2031, 2032, 2033, 2034, 2035];

    /** 年份 → 生肖（以 4 年为鼠年基准推算） */
    public static function yearShengxiao(int $year): string
    {
        $i = (($year - 4) % 12 + 12) % 12;
        return self::SHENGXIAO[$i];
    }

    /** 年份 → 干支纪年（仅天干地支拼装，不含历法换算） */
    public static function yearGanzhi(int $year): string
    {
        $gan = ['甲', '乙', '丙', '丁', '戊', '己', '庚', '辛', '壬', '癸'];
        $zhi = ['子', '丑', '寅', '卯', '辰', '巳', '午', '未', '申', '酉', '戌', '亥'];
        $i = $year - 4;
        return $gan[(($i % 10) + 10) % 10] . $zhi[(($i % 12) + 12) % 12];
    }

    public const PER_PAGE = 60;

    /** 诗词出处归类：把 70+ 个具体篇名收敛成 6 个可收录的分类页 */
    public static function poemCat(string $source): string
    {
        if (str_contains($source, '《诗经')) {
            return '诗经';
        }
        if (str_contains($source, '屈原')) {
            return '楚辞';
        }
        if (preg_match('/《(论语|道德经|孟子|孙子兵法|尚书|周易|左传|黄帝内经)/u', $source)) {
            return '诸子百家';
        }
        if (preg_match('/(苏轼|李清照|李璟|张孝祥|范仲淹|杨万里|朱熹|王安石|陆游|辛弃疾)/u', $source)) {
            return '宋词';
        }
        if (str_contains($source, '汉乐府') || str_contains($source, '孔雀东南飞')) {
            return '乐府古诗';
        }
        return '唐诗';
    }

    /** 拼音去声调后取首字母，用于 /zidian/pinyin/{字母}/ */
    public static function pinyinInitial(string $py): string
    {
        $map = [
            'ā' => 'a', 'á' => 'a', 'ǎ' => 'a', 'à' => 'a',
            'ē' => 'e', 'é' => 'e', 'ě' => 'e', 'è' => 'e',
            'ī' => 'i', 'í' => 'i', 'ǐ' => 'i', 'ì' => 'i',
            'ō' => 'o', 'ó' => 'o', 'ǒ' => 'o', 'ò' => 'o',
            'ū' => 'u', 'ú' => 'u', 'ǔ' => 'u', 'ù' => 'u',
            'ǖ' => 'v', 'ǘ' => 'v', 'ǚ' => 'v', 'ǜ' => 'v', 'ü' => 'v',
        ];
        $s = strtr(mb_strtolower(trim($py)), $map);
        return $s === '' ? '' : strtoupper(mb_substr($s, 0, 1));
    }

    // ---------------------------------------------------------------- 汉字大全

    public function zidian(): void
    {
        $byWx = [];
        foreach (Db::all('SELECT wuxing, COUNT(*) c FROM qm_char GROUP BY wuxing') as $r) {
            $byWx[$r['wuxing']] = (int) $r['c'];
        }
        $byRadical = Db::all(
            'SELECT radical_key, radical, COUNT(*) c FROM qm_char GROUP BY radical_key, radical ORDER BY c DESC, radical_key'
        );
        $byStrokes = Db::all('SELECT kangxi_strokes s, COUNT(*) c FROM qm_char GROUP BY kangxi_strokes ORDER BY s');
        $byInitial = [];
        foreach (Db::all('SELECT pinyin FROM qm_char') as $r) {
            $i = self::pinyinInitial((string) $r['pinyin']);
            if ($i !== '') {
                $byInitial[$i] = ($byInitial[$i] ?? 0) + 1;
            }
        }
        ksort($byInitial);

        view('taxonomy/hub', [
            'title'    => '汉字大全_起名常用字五行部首笔画拼音查询 · ' . app('name'),
            'desc'     => '按五行、部首、康熙笔画、拼音首字母四种维度检索起名常用字，每个字给出拼音、五行属性、笔画与字义解析，并直达该字的高分名字。',
            'keywords' => '起名常用字,汉字五行,汉字笔画,部首查字,起名用字大全',
            'h1'       => '汉字大全',
            'lead'     => '起名第一步是用字。按五行属性、部首、康熙笔画、拼音首字母四种维度定位候选字，再逐字查看字义与可搭配的名字。',
            'breadcrumb' => ['首页' => '/', '汉字大全' => '/zidian/'],
            'groups'   => [
                [
                    'title' => '聚合索引',
                    'items' => [
                        ['label' => '全字库聚合索引', 'url' => '/zidian/juhe/', 'meta' => '按拼音首字母排布全部收录字'],
                        ['label' => '标签聚合', 'url' => '/tag/', 'meta' => '按语义域、气质与名字标签交叉聚合'],
                    ],
                ],
                [
                    'title' => '按五行属性',
                    'items' => array_map(
                        static fn($w) => ['label' => $w . '属性字', 'url' => '/zidian/wuxing/' . $w . '/', 'meta' => ($byWx[$w] ?? 0) . ' 字'],
                        self::WUXING
                    ),
                ],
                [
                    'title' => '按康熙笔画',
                    'items' => array_map(
                        static fn($r) => ['label' => $r['s'] . ' 画', 'url' => '/zidian/bihua/' . $r['s'] . '/', 'meta' => $r['c'] . ' 字'],
                        $byStrokes
                    ),
                ],
                [
                    'title' => '按拼音首字母',
                    'items' => array_map(
                        static fn($k) => ['label' => $k . ' 开头', 'url' => '/zidian/pinyin/' . $k . '/', 'meta' => $byInitial[$k] . ' 字'],
                        array_keys($byInitial)
                    ),
                ],
                [
                    'title' => '按字形结构',
                    'items' => array_map(
                        static fn($r) => ['label' => $r['structure'], 'url' => '/zidian/jiegou/' . rawurlencode($r['structure']) . '/', 'meta' => $r['c'] . ' 字'],
                        Db::all('SELECT structure, COUNT(*) c FROM qm_char WHERE status = 1 AND structure <> \'\' GROUP BY structure ORDER BY c DESC')
                    ),
                ],
                [
                    'title' => '按部首',
                    'items' => array_map(
                        static fn($r) => ['label' => $r['radical'] . '部', 'url' => '/zidian/bushou/' . $r['radical_key'] . '/', 'meta' => $r['c'] . ' 字'],
                        $byRadical
                    ),
                ],
            ],
        ]);
    }

    /** /zidian/{facet}/{value}/ ：五行 / 部首 / 笔画 / 拼音 */
    public function zidianFacet(array $p): void
    {
        $facet = (string) ($p['facet'] ?? '');
        $value = (string) ($p['value'] ?? '');
        $where = '1=1';
        $args = [];
        $h1 = '';
        $lead = '';

        if ($facet === 'wuxing') {
            if (!in_array($value, self::WUXING, true)) {
                $this->notFound();
                return;
            }
            $where = 'wuxing = ?';
            $args = [$value];
            $h1 = $value . '属性起名常用字';
            $lead = '五行属' . $value . '的字，适合八字喜' . $value . '或需要补' . $value . '的宝宝。'
                . '用字建议结合姓氏音韵与整体五格一并考量，不宜只看单字属性。';
        } elseif ($facet === 'bushou') {
            $row = Db::one('SELECT radical FROM qm_char WHERE radical_key = ? LIMIT 1', [$value]);
            if (!$row) {
                $this->notFound();
                return;
            }
            $where = 'radical_key = ?';
            $args = [$value];
            $h1 = $row['radical'] . '部起名用字';
            $lead = '部首为「' . $row['radical'] . '」的起名常用字。部首既决定字形结构，也常被用来判断生肖喜忌字根。';
        } elseif ($facet === 'bihua') {
            if (!preg_match('/^\d+$/', $value)) {
                $this->notFound();
                return;
            }
            $where = 'kangxi_strokes = ?';
            $args = [(int) $value];
            $h1 = $value . '画起名用字（康熙笔画）';
            $lead = '康熙笔画为 ' . $value . ' 画的起名用字。五格数理由姓氏笔画与名字笔画推得，选字时先确认笔画口径再查数理吉凶。';
        } elseif ($facet === 'jiegou') {
            if (!in_array($value, self::JIEGOU, true)) {
                $this->notFound();
                return;
            }
            $where = 'structure = ?';
            $args = [$value];
            $h1 = $value . '结构的起名用字';
            $lead = '字形结构为「' . $value . '」的起名常用字。结构本身不影响吉凶，但两个字结构错开（如左右配上下）'
                . '比结构完全一致更匀称，也更容易写好看。';
        } elseif ($facet === 'pinyin') {
            $value = strtoupper($value);
            if (!preg_match('/^[A-Z]$/', $value)) {
                $this->notFound();
                return;
            }
            $all = Db::all('SELECT * FROM qm_char WHERE status = 1 ORDER BY kangxi_strokes, char');
            $chars = array_values(array_filter(
                $all,
                static fn($c) => self::pinyinInitial((string) $c['pinyin']) === $value
            ));
            $h1 = '拼音 ' . $value . ' 开头的起名用字';
            $lead = '拼音首字母为 ' . $value . ' 的起名用字，用于配合姓氏读音、避开声母重复与谐音。';
            $this->renderChars($h1, $lead, $chars, '/zidian/pinyin/' . $value . '/', [
                ['label' => '汉字大全', 'url' => '/zidian/'],
                ['label' => '按五行查字', 'url' => '/zidian/wuxing/' . self::WUXING[0] . '/'],
            ], ['首页' => '/', '汉字大全' => '/zidian/', $value . ' 开头' => '']);
            return;
        } elseif ($facet === 'yuyi') {
            if (!in_array($value, self::SEMANTIC, true)) {
                $this->notFound();
                return;
            }
            $where = 'semantic = ?';
            $args = [$value];
            $h1 = $value . '字大全';
            $lead = '语义域属「' . $value . '」的起名用字。同一语义域的字意象同源，'
                . '互相搭配最自然；跨域组合容易显得意象疏离，取名时可据此判断两字是否同调。';
        } elseif ($facet === 'yixiang') {
            if (!in_array($value, self::IMAGERY, true)) {
                $this->notFound();
                return;
            }
            $where = 'imagery = ?';
            $args = [$value];
            $h1 = $value . '意象起名用字';
            $lead = '意象归入「' . $value . '」大类的起名用字。意象大类是语义域的上一层归纳，'
                . '用来快速判断名字整体的画面感偏向。';
        } elseif ($facet === 'shengdiao') {
            if (!in_array($value, self::TONE, true)) {
                $this->notFound();
                return;
            }
            $where = 'tone = ?';
            $args = [$value];
            $h1 = $value . '气质起名用字';
            $lead = '气质偏「' . $value . '」的起名用字。气质是读音与字义共同给人的整体印象，'
                . '一柔一刚并置会显得气质不统一。';
        } elseif ($facet === 'xingbie') {
            if (!isset(self::GENDER_FACET[$value])) {
                $this->notFound();
                return;
            }
            $where = 'gender = ?';
            $args = [$value];
            $h1 = self::GENDER_FACET[$value];
            $lead = '按性别倾向筛选的起名用字。性别倾向只是统计上的偏向，不是硬性限制，'
                . '跨倾向用字在现实中并不少见。';
        } elseif ($facet === 'niandai') {
            if (!isset(self::ERA[$value])) {
                $this->notFound();
                return;
            }
            $where = 'era = ?';
            $args = [$value];
            $h1 = self::ERA[$value] . '用字';
            $lead = '使用年代属「' . self::ERA[$value] . '」的起名用字。用字有明显的年代感，'
                . '上一代高频用字放在今天会显旧，当代流行字则要留意撞名率。';
        } elseif ($facet === 'wanghong') {
            $where = "era = 'modern'";
            $h1 = '网红字大全';
            $lead = '近年高频出现的起名用字。这类字读音好听、字义也好，'
                . '问题在于使用密度过高，同班同届重名概率明显上升。';
        } else {
            $this->notFound();
            return;
        }

        $chars = Db::all(
            "SELECT * FROM qm_char WHERE status = 1 AND {$where} ORDER BY is_common DESC, kangxi_strokes, `char`",
            $args
        );
        $this->renderChars($h1, $lead, $chars, '/zidian/' . $facet . '/' . rawurlencode($value) . '/', [
            ['label' => '汉字大全', 'url' => '/zidian/'],
        ], ['首页' => '/', '汉字大全' => '/zidian/', $h1 => '']);
    }

    /** 字库列表统一渲染（含分页） */
    private function renderChars(string $h1, string $lead, array $chars, string $baseUrl, array $related, array $breadcrumb): void
    {
        $total = count($chars);
        $page = page_no();
        $slice = array_slice($chars, ($page - 1) * self::PER_PAGE, self::PER_PAGE);
        $faq = self::faqFor($h1, 'char', $total);
        page_guard($total, self::PER_PAGE);
        view('taxonomy/list', [
            'title'      => $h1 . '_' . $h1 . '查询与字义解析 · ' . app('name'),
            'desc'       => $lead,
            'keywords'   => $h1 . ',' . $h1 . '查询,起名用字,汉字五行笔画',
            'h1'         => $h1,
            'lead'       => $lead,
            'kind'       => 'char',
            'chars'      => $slice,
            'total'      => $total,
            'page'       => $page,
            'per'        => self::PER_PAGE,
            'base_url'   => $baseUrl,
            'faq'        => $faq,
            'jsonld'     => self::schemaFor($h1, $lead, $faq),
            'related'    => $related,
            'breadcrumb' => $breadcrumb,
        ]);
    }

    // ---------------------------------------------------------------- 年份层

    /**
     * /nianfen/ 与 /nianfen/{year}/ 与 /nianfen/{year}/{sex}/
     *
     * 「2026年宝宝取名」「2026年属马男宝宝名字」这类词每年有稳定搜索量，且逐年滚动，
     * 是少数会自然更新的长尾词簇，因此单切一层 URL 承接。
     * 页面主体不是拼凑的段落，而是该年生肖的宜忌字根 + 按性别筛选的高分名字。
     */
    public function nianfen(array $p = []): void
    {
        $yearRaw = (string) ($p['year'] ?? '');
        if ($yearRaw === '') {
            $items = [];
            foreach (self::YEARS as $y) {
                $sx = self::yearShengxiao($y);
                $items[] = ['label' => $y . '年宝宝取名', 'url' => '/nianfen/' . $y . '/',
                    'meta' => self::yearGanzhi($y) . '年 · 属' . $sx];
            }
            view('taxonomy/hub', [
                'title'    => '按出生年份取名_各年生肖宜用字与名字推荐 · ' . app('name'),
                'desc'     => '按出生年份整理取名参考：该年干支、生肖宜用字根与忌用字根，以及对应年份的高分名字。',
                'keywords' => '按年份取名,宝宝取名年份,各年属相,出生年份起名',
                'h1'       => '按出生年份取名',
                'lead'     => '生肖由出生年份决定，年份页给出该年干支与生肖宜忌字根。'
                    . '生肖只是评分的一个维度，宜用字根也不等于必须用这些字。',
                'breadcrumb' => ['首页' => '/', '按年份取名' => '/nianfen/'],
                'groups'   => [['title' => '可选年份', 'items' => $items]],
            ]);
            return;
        }

        $year = (int) $yearRaw;
        if ((string) $year !== $yearRaw || !in_array($year, self::YEARS, true)) {
            $this->notFound();
            return;
        }
        $sexRaw = (string) ($p['sex'] ?? '');
        $sexMap = ['男宝' => 'm', '女宝' => 'f'];
        if ($sexRaw !== '' && !isset($sexMap[$sexRaw])) {
            $this->notFound();
            return;
        }
        $sex = $sexMap[$sexRaw] ?? '';
        $sx = self::yearShengxiao($year);
        $gz = self::yearGanzhi($year);
        $roots = NameScorer::shengxiaoRoots($sx);
        $yiChars = $this->charsByRadicals($roots['yi']);
        $jiChars = $this->charsByRadicals($roots['ji']);

        $sexLabel = $sex === 'm' ? '男宝宝' : ($sex === 'f' ? '女宝宝' : '宝宝');
        $h1 = $year . '年' . $sexLabel . '取名';
        $base = '/nianfen/' . $year . '/' . ($sexRaw === '' ? '' : rawurlencode($sexRaw) . '/');

        // 名字池：按性别取，再把含宜用字根的排到前面——宜用字根是这一页的立论依据，
        // 排在前面才与页面主题一致，而不是单纯按分数排。
        $where = $sex === '' ? '' : ' AND gender = ?';
        $args = $sex === '' ? [] : [$sex];
        $pool = Db::all(
            'SELECT id, name, pinyin, wuxing, score, culture, metaphysics, gender FROM qm_name
             WHERE 1=1' . $where . ' ORDER BY score DESC, id ASC LIMIT 400',
            $args
        );
        $yiSet = [];
        foreach ($yiChars as $c) {
            $yiSet[$c['char']] = true;
        }
        $hit = [];
        $rest = [];
        foreach ($pool as $r) {
            $n = (string) $r['name'];
            $has = false;
            foreach (preg_split('//u', $n, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $ch) {
                if (isset($yiSet[$ch])) {
                    $has = true;
                    break;
                }
            }
            if ($has) {
                $hit[] = $r;
            } else {
                $rest[] = $r;
            }
        }
        // 名字池 = 命中宜用字根的排前 + 其余补后。分页必须切这个池，
        // 否则 ?p=N 会永远渲染同一批 40 条（旧写法把首屏写死成 array_slice(..., 0, 40)）。
        $poolAll = array_merge($hit, $rest);
        $totalHit = count($hit);
        $total = count($poolAll);
        $page = page_no();
        $rows = array_slice($poolAll, ($page - 1) * self::PER_PAGE, self::PER_PAGE);

        $yiList = implode('、', array_map(static fn($c) => $c['char'], array_slice($yiChars, 0, 24)));
        $jiList = implode('、', array_map(static fn($c) => $c['char'], array_slice($jiChars, 0, 24)));
        $lead = $year . '年是' . $gz . '年，生肖属' . $sx . '。属' . $sx . '宝宝的宜用字根为'
            . implode('、', $roots['yi']) . '，忌用字根为' . implode('、', $roots['ji']) . '。'
            . '字根喜忌属民间约定，只占整套评分的一部分，定名仍应结合读音、字义与日常书写。';

        $faq = [
            ['q' => $year . '年出生的宝宝属什么？', 'a' => $year . '年为' . $gz . '年，生肖属' . $sx . '。'
                . '生肖以农历年为界，年初年末出生需按立春或春节口径确认，两种口径在民间都有使用。'],
            ['q' => '属' . $sx . '的宝宝宜用哪些字根？', 'a' => '站内采用的宜用字根为' . implode('、', $roots['yi'])
                . '，忌用字根为' . implode('、', $roots['ji'])
                . '。据此筛出的常用字有 ' . ($yiList ?: '暂无') . '。生肖用字只是一项参考，不宜作为唯一依据。'],
            ['q' => '这一页的名字是怎么来的？', 'a' => '先从站内名字库按性别取高分名字，再把含宜用字根的名字排在前面。'
                . '共 ' . $totalHit . ' 个名字命中宜用字根。每个名字都可点进详情查看八维评分明细。'],
        ];

        page_guard($total, self::PER_PAGE);
        view('taxonomy/list', [
            'title'    => $h1 . '_' . $year . '年属' . $sx . '宝宝名字推荐与宜用字 · ' . app('name'),
            'desc'     => $year . '年（' . $gz . '年·属' . $sx . '）' . $sexLabel . '取名参考：生肖宜用字根与忌用字根，'
                . '以及按八维评分排序的' . $year . '年高分名字。',
            'keywords' => $year . '年宝宝取名,' . $year . '年' . $sexLabel . '名字,' . $year . '年属' . $sx . '取名,'
                . $year . '年出生起名,属' . $sx . '宜用字',
            'h1'         => $h1,
            'lead'       => $lead,
            'kind'       => 'name',
            'rows'       => $rows,
            'total'      => $total,
            'page'       => $page,
            'per'        => self::PER_PAGE,
            'base_url'   => $base,
            'faq'        => $faq,
            'jsonld'     => self::schemaFor($h1, $lead, $faq),
            'related'    => $this->nianfenRelated($year, $sexRaw),
            'breadcrumb' => ['首页' => '/', '按年份取名' => '/nianfen/', $year . '年' => '/nianfen/' . $year . '/']
                + ($sexRaw === '' ? [] : [$sexLabel => '']),
        ]);
    }

    /** 年份页的横向内链：同性别其它年份、该年生肖、五行、姓氏 */
    private function nianfenRelated(int $year, string $sexRaw): array
    {
        $sx = self::yearShengxiao($year);
        $rel = [
            ['label' => '属' . $sx . '起名', 'url' => '/shengxiao/' . rawurlencode($sx) . '/'],
            ['label' => '生肖起名总览', 'url' => '/shengxiao/'],
            ['label' => '五行起名', 'url' => '/wuxing/'],
            ['label' => '姓氏大全', 'url' => '/xingshi/'],
        ];
        // 性别子分面互链：年份页 → 该年男宝/女宝；子页 → 年页 + 另一性别。
        // 缺了这段，/nianfen/{年}/{男宝|女宝}/ 24 个页面只有兄弟页互链，从首页走不到。
        if ($sexRaw === '') {
            foreach (['男宝', '女宝'] as $g) {
                $rel[] = ['label' => $year . '年' . $g . '取名',
                    'url' => '/nianfen/' . $year . '/' . rawurlencode($g) . '/'];
            }
        } else {
            $rel[] = ['label' => $year . '年取名总览', 'url' => '/nianfen/' . $year . '/'];
            foreach (['男宝', '女宝'] as $g) {
                if ($g !== $sexRaw) {
                    $rel[] = ['label' => $year . '年' . $g . '取名',
                        'url' => '/nianfen/' . $year . '/' . rawurlencode($g) . '/'];
                }
            }
        }
        foreach (self::YEARS as $y) {
            if ($y === $year) {
                continue;
            }
            $rel[] = ['label' => $y . '年取名', 'url' => '/nianfen/' . $y . '/'
                . ($sexRaw === '' ? '' : rawurlencode($sexRaw) . '/')];
        }
        return $rel;
    }

    // ---------------------------------------------------------------- 姓氏大全

    public function xingshi(): void
    {
        $rows = Db::all('SELECT surname, pinyin, type, strokes FROM qm_surname ORDER BY strokes, surname');
        $byStrokes = [];
        foreach ($rows as $r) {
            $byStrokes[(int) $r['strokes']][] = $r;
        }
        ksort($byStrokes);

        view('taxonomy/hub', [
            'title'    => '姓氏大全_百家姓拼音笔画与源流查询 · ' . app('name'),
            'desc'     => '收录 ' . count($rows) . ' 个常见姓氏，按笔画分组，给出拼音、单复姓与姓氏源流，并直达该姓的高分名字推荐。',
            'keywords' => '姓氏大全,百家姓,姓氏笔画,姓氏拼音,姓氏源流,单姓复姓',
            'h1'       => '姓氏大全',
            'lead'     => '起名先定姓。姓氏笔画决定五格数理的起点，姓氏读音决定名字音韵的落点，'
                . '同一个名字配不同姓氏，读感与数理都会变。',
            'breadcrumb' => ['首页' => '/', '姓氏大全' => '/xingshi/'],
            'groups'   => array_map(
                static fn($s) => [
                    'title' => $s . ' 画',
                    'items' => array_map(
                        static fn($r) => ['label' => $r['surname'], 'url' => '/xingshi/' . rawurlencode($r['surname']) . '/', 'meta' => $r['pinyin']],
                        $byStrokes[$s]
                    ),
                ],
                array_keys($byStrokes)
            ),
        ]);
    }

    // ---------------------------------------------------------------- 诗词起名

    public function shici(array $p = []): void
    {
        $cat = (string) ($p['cat'] ?? '');
        $all = Db::all('SELECT `char`, line, source, author FROM qm_poem ORDER BY id');
        $grouped = [];
        foreach ($all as $r) {
            $grouped[self::poemCat((string) $r['source'])][] = $r;
        }

        if ($cat === '') {
            $groups = [];
            foreach (self::POEM_CATS as $c) {
                if (!empty($grouped[$c])) {
                    $groups[] = [
                        'title' => $c . '起名',
                        'items' => [[
                            'label' => $c,
                            'url'   => '/shici/' . rawurlencode($c) . '/',
                            'meta'  => count($grouped[$c]) . ' 条可用出处',
                        ]],
                    ];
                }
            }
            view('taxonomy/hub', [
                'title'    => '诗词起名_诗经楚辞唐诗宋词取名出处查询 · ' . app('name'),
                'desc'     => '按《诗经》《楚辞》、唐诗、宋词、诸子百家、乐府古诗分类整理起名可用原句，每句标注出处与作者，可直达对应字的解析。',
                'keywords' => '诗词起名,诗经取名,楚辞取名,唐诗取名,宋词取名,古诗词取名',
                'h1'       => '诗词起名',
                'lead'     => '站内每条出处都逐句核验：原句里确实含该字，才作为起名依据。'
                    . '这样引出来的典故经得起查，不会出现「出处里根本没有这个字」的情况。',
                'breadcrumb' => ['首页' => '/', '诗词起名' => '/shici/'],
                'groups'   => $groups,
            ]);
            return;
        }

        if (!in_array($cat, self::POEM_CATS, true) || empty($grouped[$cat])) {
            $this->notFound();
            return;
        }

        $rows = $grouped[$cat];
        $page = page_no();
        $total = count($rows);
        view('taxonomy/list', [
            'title'    => $cat . '起名_出自' . $cat . '的宝宝名字与出处查询 · ' . app('name'),
            'desc'     => '整理出自' . $cat . '的起名用字与原文出处，共 ' . $total . ' 条，每条给出原句、出处与作者，可直达该字的五行、笔画与高分名字。',
            'keywords' => $cat . '起名,' . $cat . '取名,出自' . $cat . '的名字,' . $cat . '宝宝名字',
            'h1'       => $cat . '起名',
            'lead'     => '下列用字均取自' . $cat . '原文，已逐条核对原句中确实含该字。'
                . '取名时可优先考虑既有出处、读音又顺的组合。',
            'kind'       => 'poem',
            'poems'      => array_slice($rows, ($page - 1) * self::PER_PAGE, self::PER_PAGE),
            'total'      => $total,
            'page'       => $page,
            'per'        => self::PER_PAGE,
            'base_url'   => '/shici/' . rawurlencode($cat) . '/',
            'faq'        => $faq = self::faqFor($cat . '起名', 'poem', $total),
            'jsonld'     => self::schemaFor($cat . '起名', '整理出自' . $cat . '的起名用字与原文出处。', $faq),
            'related'    => array_map(
                static fn($c) => ['label' => $c . '起名', 'url' => '/shici/' . rawurlencode($c) . '/'],
                self::POEM_CATS
            ),
            'breadcrumb' => ['首页' => '/', '诗词起名' => '/shici/', $cat => ''],
        ]);
    }

    // ---------------------------------------------------------------- 生肖起名

    public function shengxiao(array $p = []): void
    {
        $sx = (string) ($p['sx'] ?? '');
        if ($sx === '') {
            view('taxonomy/hub', [
                // 栏目名先给通用话题（十二生肖、属相年份对照），再挂起名需求：
                // 只写「生肖起名」等于放弃了「十二生肖是什么」「我属什么」这部分通用搜索。
                'title'    => '十二生肖_属相年份对照与起名宜用字忌用字 · ' . app('name'),
                'desc'     => '十二生肖与出生年份对照，每个属相的起名宜用字根、忌用字根，并列出对应部首下的起名常用字，可直达该字解析与高分名字。',
                'keywords' => '十二生肖,属相年份对照,生肖起名,十二生肖取名,属相宜用字,生肖忌用字',
                'h1'       => '十二生肖与起名用字',
                'lead'     => '十二生肖对应十二地支，也对应固定的出生年份。这里既给出属相与年份的对照，'
                    . '也给出每个属相的起名字根喜忌。生肖用字是民间流传最广的一支起名依据，核心是字根喜忌；'
                    . '它只占整套评分的一小部分，建议作为参考而非唯一标准。',
                'breadcrumb' => ['首页' => '/', '生肖起名' => '/shengxiao/'],
                'groups'   => [[
                    'title' => '十二生肖',
                    'items' => array_map(
                        static fn($s) => ['label' => '属' . $s, 'url' => '/shengxiao/' . rawurlencode($s) . '/', 'meta' => '宜用字根 / 忌用字根'],
                        self::SHENGXIAO
                    ),
                ]],
            ]);
            return;
        }
        if (!in_array($sx, self::SHENGXIAO, true)) {
            $this->notFound();
            return;
        }

        $roots = NameScorer::shengxiaoRoots($sx);
        $yiChars = $this->charsByRadicals($roots['yi']);
        $jiChars = $this->charsByRadicals($roots['ji']);

        // 生肖页原来只有一句字根罗列。补上三块可核验的内容：
        // 地支与五行（固定规则）、宜用字的规模与五行分布（按字库实时统计）、相合属相（传统说法）。
        // 这些都是稳定常识或真实统计，不编造流派解释。
        $zhiWx = [
            '鼠' => ['子', '水'], '牛' => ['丑', '土'], '虎' => ['寅', '木'], '兔' => ['卯', '木'],
            '龙' => ['辰', '土'], '蛇' => ['巳', '火'], '马' => ['午', '火'], '羊' => ['未', '土'],
            '猴' => ['申', '金'], '鸡' => ['酉', '金'], '狗' => ['戌', '土'], '猪' => ['亥', '水'],
        ];
        $hePairs = [
            '鼠' => ['牛'], '牛' => ['鼠'], '虎' => ['猪'], '兔' => ['狗'],
            '龙' => ['鸡'], '蛇' => ['猴'], '马' => ['羊'], '羊' => ['马'],
            '猴' => ['蛇'], '鸡' => ['龙'], '狗' => ['兔'], '猪' => ['虎'],
        ];
        [$zhi, $wx] = $zhiWx[$sx];
        $yiCount = count($yiChars);
        $jiCount = count($jiChars);
        $dist = [];
        foreach ($yiChars as $__c) {
            $w = (string) ($__c['wuxing'] ?? '');
            if ($w !== '') { $dist[$w] = ($dist[$w] ?? 0) + 1; }
        }
        $distTxt = '';
        if ($dist) {
            arsort($dist);
            $parts = [];
            foreach ($dist as $w => $n) { $parts[] = $w . '行 ' . $n . ' 个'; }
            $distTxt = '这些宜用字的五行分布是' . implode('、', $parts) . '。';
        }
        $heTxt = isset($hePairs[$sx])
            ? '传统说法里' . $sx . '与' . implode('、', $hePairs[$sx]) . '相合，两个属相的用字习惯有重叠，可以互相参考。'
            : '';
        // 字根键名要翻成中文部首再展示，否则页面上会出现 shuip、mian 这种内部标识。
        $rname = [
            'cao'=>'艹','mu'=>'木','zhu'=>'竹','he'=>'禾','si'=>'糸','jinbu'=>'巾','zhou'=>'舟','gong'=>'弓',
            'huo'=>'日/火','xin'=>'心','li'=>'立','nv'=>'女','mueye'=>'目','tu'=>'土','shan'=>'山','shi'=>'石',
            'tian'=>'田','fu'=>'阝','yu'=>'玉','mian'=>'宀','yang'=>'羊','jin'=>'金','jinp'=>'钅','dao'=>'刀/刂',
            'li2'=>'力','kou'=>'口','yan'=>'言','bei'=>'贝','bai'=>'白','you'=>'酉','shuip'=>'氵','shui'=>'水',
            'yurain'=>'雨','zi'=>'子','yue'=>'月','yufish'=>'鱼','xuan'=>'玄',
        ];
        $fmtRoots = static function (array $ks) use ($rname): string {
            if (!$ks) { return '—'; }
            return implode('、', array_map(static fn($k) => $rname[$k] ?? $k, $ks));
        };
        $jiNote = $roots['ji'] ? '' : '本属相在站内字库没有可对应的忌用部首，因此不列忌用字。';
        // 传统上有效、但字库无字的字根：如实说明缺口，而不是静默当成「无忌用字」。
        $uncov = NameScorer::SX_UNCOVERED[$sx] ?? [];
        $uncovTxt = $uncov
            ? '传统说法里还应避开' . implode('、', $uncov) . '，但站内字库目前未收录这些部首的字，所以没列入忌用字。'
            : '';

        // 该生肖对应的近年年份。鼠年 2020 为基准，year % 12 == 4 即鼠年。
        // 单生肖页只写「属龙起名」会丢掉「属龙是哪年」这部分通用搜索，标题里补上。
        $sxIdx = array_search($sx, self::SHENGXIAO, true);
        $years = [];
        $nowY  = (int) date('Y');
        for ($y = $nowY - 11; $y <= $nowY + 12; $y++) {
            if (((($y - 4) % 12) + 12) % 12 === $sxIdx) { $years[] = $y; }
        }
        $years = array_slice($years, 0, 3);
        $yearTxt = $years ? implode('、', $years) . '年' : '';

        $sexRaw = (string) ($p['sex'] ?? '');
        $sex = $this->parseSex($sexRaw);
        if ($sex === null) {
            $this->notFound();
            return;
        }
        $sexLabel = $sex === 'm' ? '男宝宝' : ($sex === 'f' ? '女宝宝' : '宝宝');
        $sexSuffix = $sex === '' ? '' : $sexLabel;
        $names = $sex === '' ? [] : $this->facetNames($sx, '', $sex);

        view('taxonomy/list', [
            'title'    => '属' . $sx . '_' . $yearTxt . '出生与' . $sexSuffix . '起名宜用字忌用字 · ' . app('name'),
            'desc'     => '属' . $sx . '的宝宝起名宜用字根与忌用字根汇总，列出对应部首下的起名常用字及五行、笔画，并直达高分名字推荐。',
            'keywords' => '属' . $sx . '起名,属' . $sx . '宜用字,属' . $sx . '忌用字,' . $sx . $sexSuffix . '名字',
            'h1'       => '属' . $sx . $sexSuffix . '起名用字',
            'names'      => $names,
            'namesTitle' => $sex === '' ? '' : '属' . $sx . '的' . $sexLabel . '名字',
            'namesLead'  => $sex === '' ? '' : '下列名字均含属' . $sx . '的宜用字根，并按综合评分排序。',
            'lead'     => '属' . $sx . '对应地支「' . $zhi . '」，五行属' . $wx . '，近年对应年份为' . $yearTxt . '。'
                . '宜用字根：' . $fmtRoots($roots['yi'])
                . '；忌用字根：' . $fmtRoots($roots['ji']) . '。'
                . $jiNote . $uncovTxt
                . '按这套字根，站内字库筛出宜用字 ' . $yiCount . ' 个、忌用字 ' . $jiCount . ' 个。'
                . $distTxt . $heTxt
                . '字根喜忌属民间约定，各流派说法不完全一致，此处仅作为一种参考口径。',
            'kind'       => 'charpair',
            'groups'     => [
                ['title' => '宜用字（推荐优先）', 'chars' => $yiChars],
                ['title' => '忌用字（尽量避开）', 'chars' => $jiChars],
            ],
            'faq'        => $faq = self::faqFor('属' . $sx . '起名用字', 'char', count($yiChars) + count($jiChars)),
            'jsonld'     => self::schemaFor('属' . $sx . '起名用字', '属' . $sx . '的宝宝起名宜用字根与忌用字根汇总。', $faq),
            'related'    => array_merge(
                array_map(
                    static fn($s) => ['label' => '属' . $s, 'url' => '/shengxiao/' . rawurlencode($s) . '/'],
                    self::SHENGXIAO
                ),
                array_map(
                    static fn($g) => ['label' => '属' . $sx . $g, 'url' => '/shengxiao/' . rawurlencode($sx) . '/' . rawurlencode($g) . '/'],
                    ['男宝', '女宝']
                ),
                array_map(
                    static fn($w) => ['label' => '属' . $sx . '补' . $w, 'url' => '/wuxing/' . rawurlencode($w) . '/'],
                    self::WUXING
                )
            ),
            'breadcrumb' => ['首页' => '/', '生肖起名' => '/shengxiao/', '属' . $sx => '/shengxiao/' . rawurlencode($sx) . '/']
                + ($sex === '' ? [] : [$sexLabel => '']),
        ]);
    }

    /**
     * 生肖 / 五行 分面的性别子页名字列表。
     *
     * 性别是叠加在这两个维度上的第二层切分。子页的名字必须真的按性别筛过，
     * 否则和父页输出同一批名字，只是标题不同，属于典型的重复页。
     */
    private function facetNames(string $sx, string $wx, string $sex): array
    {
        $args = [];
        $where = '1=1';
        if ($sex !== '') {
            $where .= ' AND gender = ?';
            $args[] = $sex;
        }
        if ($wx !== '') {
            $where .= ' AND wuxing LIKE ?';
            $args[] = '%' . $wx . '%';
        }
        $rows = Db::all(
            'SELECT id, name, pinyin, wuxing, score, culture, metaphysics, gender
             FROM qm_name WHERE ' . $where . ' ORDER BY score DESC, id ASC LIMIT 400',
            $args
        );
        if ($sx === '') {
            return array_slice($rows, 0, 36);
        }
        $roots = NameScorer::shengxiaoRoots($sx);
        if (!$roots['yi']) {
            return array_slice($rows, 0, 36);
        }
        $yiSet = [];
        foreach ($this->charsByRadicals($roots['yi']) as $c) {
            $yiSet[$c['char']] = true;
        }
        $hit = [];
        foreach ($rows as $r) {
            foreach (preg_split('//u', (string) $r['name'], -1, PREG_SPLIT_NO_EMPTY) ?: [] as $ch) {
                if (isset($yiSet[$ch])) {
                    $hit[] = $r;
                    break;
                }
            }
        }
        return array_slice($hit, 0, 36);
    }

    /** 解析性别段（男宝 / 女宝），非法值返回 null */
    private function parseSex(string $raw): ?string
    {
        if ($raw === '') {
            return '';
        }
        if ($raw === '男宝') {
            return 'm';
        }
        if ($raw === '女宝') {
            return 'f';
        }
        return null;
    }

    /** 按部首 key 列表取字（生肖字根用的是部首 key） */
    private function charsByRadicals(array $keys): array
    {
        if (!$keys) {
            return [];
        }
        $ph = implode(',', array_fill(0, count($keys), '?'));
        return Db::all(
            "SELECT * FROM qm_char WHERE status = 1 AND radical_key IN ({$ph}) ORDER BY is_common DESC, kangxi_strokes, `char`",
            array_values($keys)
        );
    }

    // ---------------------------------------------------------------- 五行起名

    public function wuxing(array $p = []): void
    {
        $wx = (string) ($p['wx'] ?? '');
        if ($wx === '') {
            view('taxonomy/hub', [
                'title'    => '五行起名_金木水火土用字与补五行方法 · ' . app('name'),
                'desc'     => '按金木水火土五行分类整理起名用字，说明八字喜用神与五行补法的关系，可直达该五行的常用字与高分名字。',
                'keywords' => '五行起名,五行属金的字,五行属木的字,喜用神起名,补五行',
                'h1'       => '五行起名',
                'lead'     => '五行起名的关键不是「缺什么补什么」，而是先判喜用神、再补喜用。'
                    . '本页按五行归类用字，具体补哪一行需结合八字喜忌判断。',
                'breadcrumb' => ['首页' => '/', '五行起名' => '/wuxing/'],
                'groups'   => [[
                    'title' => '按五行',
                    'items' => array_map(
                        static fn($w) => [
                            'label' => $w . '属性',
                            'url'   => '/wuxing/' . rawurlencode($w) . '/',
                            'meta'  => '用字 + 起名方法',
                        ],
                        self::WUXING
                    ),
                ]],
            ]);
            return;
        }
        if (!in_array($wx, self::WUXING, true)) {
            $this->notFound();
            return;
        }

        $chars = Db::all(
            'SELECT * FROM qm_char WHERE status = 1 AND wuxing = ? ORDER BY is_common DESC  , kangxi_strokes, `char`',
            [$wx]
        );
        $tip = [
            '金' => '金主义，用字多取金属、玉石、刀器与音律之象。八字喜金者可用，但金过旺而日主弱时需谨慎。',
            '木' => '木主仁，用字多取草木、竹禾、丝巾之象。木旺者再用木字，容易偏于柔缓。',
            '水' => '水主智，用字多取江海雨露之象。水宜生木，但寒湿格局需配火调候。',
            '火' => '火主礼，用字多取日光、灯火、温热之象。火宜生土，但燥热格局需配水调候。',
            '土' => '土主信，用字多取山石、田土、宫室之象。土宜生金，但土重者需以木疏之。',
        ][$wx];

        $sexRaw = (string) ($p['sex'] ?? '');
        $sex = $this->parseSex($sexRaw);
        if ($sex === null) {
            $this->notFound();
            return;
        }
        $sexLabel = $sex === 'm' ? '男宝宝' : ($sex === 'f' ? '女宝宝' : '宝宝');
        $sexSuffix = $sex === '' ? '' : $sexLabel;
        $names = $sex === '' ? [] : $this->facetNames('', $wx, $sex);
        // 性别子分面互链：父页要能进入子页，否则 /wuxing/{五行}/{男宝|女宝}/ 只能靠 sitemap 被发现。
        $genderRel = [];
        if ($sexRaw === '') {
            foreach (['男宝', '女宝'] as $g) {
                $genderRel[] = ['label' => $wx . '行' . $g . '名字',
                    'url' => '/wuxing/' . rawurlencode($wx) . '/' . rawurlencode($g) . '/'];
            }
        } else {
            $genderRel[] = ['label' => $wx . '行起名总览', 'url' => '/wuxing/' . rawurlencode($wx) . '/'];
            foreach (['男宝', '女宝'] as $g) {
                if ($g !== $sexRaw) {
                    $genderRel[] = ['label' => $wx . '行' . $g . '名字',
                        'url' => '/wuxing/' . rawurlencode($wx) . '/' . rawurlencode($g) . '/'];
                }
            }
        }
        $wuxingPage = page_no();
        page_guard(count($chars), self::PER_PAGE);

        view('taxonomy/list', [
            'title'    => '五行属' . $wx . '的起名用字_' . $wx . '属性' . $sexSuffix . '名字大全 · ' . app('name'),
            'desc'     => '五行属' . $wx . '的起名常用字共 ' . count($chars) . ' 个，含拼音、康熙笔画与字义解析，' . $tip,
            'keywords' => '五行属' . $wx . '的字,' . $wx . '属性起名,喜用神' . $wx . ',' . $wx . $sexSuffix . '名字',
            'h1'       => '五行属' . $wx . '的起名用字' . ($sex === '' ? '' : '（' . $sexLabel . '）'),
            'names'      => $names,
            'namesTitle' => $sex === '' ? '' : '五行属' . $wx . '的' . $sexLabel . '名字',
            'namesLead'  => $sex === '' ? '' : '下列名字至少有一个字属' . $wx . '，并按综合评分排序。',
            'lead'     => $tip . '本站五行按部首归类，属学派相关约定，不同流派口径可能不同。',
            'kind'       => 'char',
            'chars'      => array_slice($chars, ($wuxingPage - 1) * self::PER_PAGE, self::PER_PAGE),
            'total'      => count($chars),
            'page'       => $wuxingPage,
            'per'        => self::PER_PAGE,
            'base_url'   => '/wuxing/' . rawurlencode($wx) . '/' . ($sexRaw === '' ? '' : rawurlencode($sexRaw) . '/'),
            'faq'        => $faq = self::faqFor('五行属' . $wx . '的起名用字', 'char', count($chars)),
            'jsonld'     => self::schemaFor('五行属' . $wx . '的起名用字', $tip, $faq),
            'related'    => array_merge(
                array_map(
                    static fn($w) => ['label' => '五行属' . $w, 'url' => '/wuxing/' . rawurlencode($w) . '/'],
                    array_values(array_filter(self::WUXING, static fn($w) => $w !== $wx))
                ),
                $genderRel,
                [['label' => '该五行的高分名字', 'url' => '/mingzi/?wx=' . rawurlencode($wx)]]
            ),
            'breadcrumb' => ['首页' => '/', '五行起名' => '/wuxing/', '属' . $wx => ''],
        ]);
    }

    // ---------------------------------------------------------------- 榜单

    public function paihang(): void
    {
        $boards = [
            ['label' => '综合高分榜', 'url' => '/mingzi/', 'meta' => '全部名字按综合评分排序'],
            ['label' => '男孩名字榜', 'url' => '/mingzi/?g=m', 'meta' => '男宝宝高分名字'],
            ['label' => '女孩名字榜', 'url' => '/mingzi/?g=f', 'meta' => '女宝宝高分名字'],
            ['label' => '中性名字榜', 'url' => '/mingzi/?g=u', 'meta' => '男女皆可的中性名字'],
        ];
        foreach (self::WUXING as $w) {
            $boards[] = ['label' => $w . '属性高分榜', 'url' => '/mingzi/?wx=' . rawurlencode($w), 'meta' => '五行属' . $w . '的高分名字'];
        }

        view('taxonomy/hub', [
            'title'    => '名字排行榜_高分宝宝名字榜单大全 · ' . app('name'),
            'desc'     => '按综合评分、性别、五行维度整理的高分名字榜单，每个名字给出八维评分明细与命理分、文化分双分参考。',
            'keywords' => '名字排行榜,高分名字,宝宝名字榜单,好名字推荐',
            'h1'       => '名字排行榜',
            'lead'     => '榜单按站内评分排序，评分口径公开可复算：音韵、字义、搭配、独特、五行、五格、生肖、字形八项加权。'
                . '排名靠前只说明在站内口径下得分高，不代表唯一正确答案。',
            'breadcrumb' => ['首页' => '/', '名字排行榜' => '/paihang/'],
            'groups'   => [['title' => '榜单入口', 'items' => $boards]],
        ]);
    }

    /** /zidian/juhe/ ：全字库聚合索引，按拼音首字母分组，一页铺开供爬虫与用户检索 */
    public function juhe(): void
    {
        $chars = Db::all('SELECT * FROM qm_char WHERE status = 1 ORDER BY pinyin, `char`');
        $groups = [];
        foreach ($chars as $c) {
            $i = self::pinyinInitial((string) $c['pinyin']);
            $groups[$i === '' ? '其他' : $i][] = $c;
        }
        ksort($groups);
        view('taxonomy/list', [
            'title'    => '起名用字聚合索引_按拼音查全部收录汉字 · ' . app('name'),
            'desc'     => '把站内收录的 ' . count($chars) . ' 个起名常用字按拼音首字母铺开成一页索引，每个字直达其拼音、五行、康熙笔画、字形结构与字义解析。',
            'keywords' => '起名用字大全,汉字索引,按拼音查字,起名常用字表',
            'h1'       => '起名用字聚合索引',
            'lead'     => '这一页把所有收录字按拼音首字母铺开，方便按读音找字。找字也可以直接走四个分面：'
                . '五行、部首、康熙笔画、字形结构。',
            'kind'       => 'charmap',
            'groups'     => $groups,
            'total'      => count($chars),
            'page'       => 1,
            'per'        => count($chars),
            'base_url'   => '/zidian/juhe/',
            'related'    => [
                ['label' => '按五行查字', 'url' => '/zidian/wuxing/' . self::WUXING[0] . '/'],
                ['label' => '按部首查字', 'url' => '/zidian/'],
                ['label' => '标签聚合', 'url' => '/tag/'],
            ],
            'faq'        => $faq = self::faqFor('起名用字聚合索引', 'char', count($chars)),
            'jsonld'     => self::schemaFor('起名用字聚合索引', '按拼音首字母铺开的起名用字索引。', $faq),
            'breadcrumb' => ['首页' => '/', '汉字大全' => '/zidian/', '聚合索引' => ''],
        ]);
    }

    // ---------------------------------------------------------------- 标签聚合层

    /**
     * 标签定义：slug => [label, group, type, field, value, desc]。
     * 标签层是跨栏目互链的枢纽——同一个标签既串起字库，也串起名字库。
     */
    public static function tagDefs(): array
    {
        // 请求级缓存：首页、/tag/、标签详情都会调它，每次都要跑一遍 tags 聚合查询
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        $defs = [];
        foreach (HumanTouch::DOMAIN_CLASS as $dom => $cls) {
            $defs[$dom . '字'] = [
                'label' => $dom . '字', 'group' => '按语义域（字）', 'type' => 'char',
                'field' => 'semantic', 'value' => $dom,
                'desc' => '语义域属「' . $dom . '」的起名用字，归入' . $cls . '类意象。'
                    . '同域或同大类的字互相搭配最自然，跨大类搭配容易显得意象疏离。',
            ];
        }
        $defs['柔美字'] = ['label' => '柔美字', 'group' => '按气质（字）', 'type' => 'char', 'field' => 'tone', 'value' => '柔',
            'desc' => '气质偏柔美的起名用字，多用于女名。与刚健字并置会显得气质不统一。'];
        $defs['刚健字'] = ['label' => '刚健字', 'group' => '按气质（字）', 'type' => 'char', 'field' => 'tone', 'value' => '刚',
            'desc' => '气质偏刚健的起名用字，多用于男名。与柔美字并置会显得气质不统一。'];

        // 泛名字与商业起名的取字范围也做成标签，让新条线并入横向互链网络
        $defs['小名用字'] = ['label' => '小名用字', 'group' => '按用途（字）', 'type' => 'char', 'field' => '', 'value' => '',
            'where' => "status = 1 AND kangxi_strokes <= 10 AND gender <> 'm'",
            'desc' => '笔画少、读音轻的字，适合做小名乳名。小名不上户口，不必按康熙口径严格核笔画。'];
        $defs['字号用字'] = ['label' => '字号用字', 'group' => '按用途（字）', 'type' => 'char', 'field' => '', 'value' => '',
            'where' => "status = 1 AND semantic IN ('德行','才学','玉石','金器','天象','山石','宫室')",
            'desc' => '气象端正、适合做企业字号的字。公司名、店铺名、品牌名与商标名的字号都从这里取。'];
        $defs['宠物名用字'] = ['label' => '宠物名用字', 'group' => '按用途（字）', 'type' => 'char', 'field' => '', 'value' => '',
            'where' => "status = 1 AND kangxi_strokes <= 9 AND semantic IN ('草木','天象','水文','姿容','玉石')",
            'desc' => '笔画少、意象轻盈的字。站内字库按人名用字整理，宠物名常用词覆盖有限，这里是可用范围。'];

        // 名字标签来自站内评分产出的 qm_name.tags，取出现频次最高的若干组合拆分。
        // 这条 GROUP BY 要扫全表 qm_name（近万行），而标签只在内容重新生成时才会变，
        // 所以缓存 10 分钟：/tag/ 与每个标签详情页都要调本方法，命中缓存后这次扫描归零。
        $rows = cache_remember('tag_name_defs', 600, static fn(): array => Db::all(
            "SELECT tags FROM qm_name WHERE tags <> '' GROUP BY tags ORDER BY COUNT(*) DESC LIMIT 60"
        ));
        foreach ($rows as $r) {
            foreach (explode(',', (string) $r['tags']) as $t) {
                $t = trim($t);
                if ($t !== '' && !isset($defs[$t])) {
                    $defs[$t] = ['label' => $t, 'group' => '按名字标签（名）', 'type' => 'name', 'field' => 'tags', 'value' => $t,
                        'desc' => '站内评分给名字打上「' . $t . '」标签，说明该名字在这一项上达到阈值，按综合评分排序。'];
                }
            }
        }
        return $cache = $defs;
    }

    /**
     * 名字标签命中数：一次聚合算完。
     * 原先在 /tag/ 里对每个标签各跑一次 `tags LIKE '%x%'`，30 个标签就是 30 次全表扫描
     *（实测 967ms）。这里改成读一次 tags 分组，再在 PHP 里按标签累加。
     */
    private static function tagCounts(): array
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        // 同样是全表分组，缓存 10 分钟：标签命中数在缓存有效期内不会变。
        return $cache = cache_remember('tag_counts', 600, static function (): array {
            $counts = [];
            foreach (Db::all("SELECT tags, COUNT(*) c FROM qm_name WHERE tags <> '' GROUP BY tags") as $r) {
                $c = (int) $r['c'];
                foreach (explode(',', (string) $r['tags']) as $t) {
                    $t = trim($t);
                    if ($t !== '') {
                        $counts[$t] = ($counts[$t] ?? 0) + $c;
                    }
                }
            }
            return $counts;
        });
    }

    /**
     * 字标签命中数：把所有 COUNT 合并成一次 qm_char 扫描。
     * 原先 /tag/ 对每个字标签各跑一次 `COUNT(*) FROM qm_char WHERE ...`，15 个标签就是 15 次扫描。
     */
    private static function charTagCounts(array $defs): array
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        $exprs = [];
        $args = [];
        foreach ($defs as $slug => $d) {
            if (($d['type'] ?? '') !== 'char') {
                continue;
            }
            $alias = '`' . str_replace('`', '', (string) $slug) . '`';
            if (!empty($d['where'])) {
                $exprs[$slug] = 'SUM(CASE WHEN ' . $d['where'] . ' THEN 1 ELSE 0 END) AS ' . $alias;
            } else {
                $exprs[$slug] = 'SUM(CASE WHEN status = 1 AND `' . $d['field'] . '` = ? THEN 1 ELSE 0 END) AS ' . $alias;
                $args[] = $d['value'];
            }
        }
        if (!$exprs) {
            return $cache = [];
        }
        $row = Db::one('SELECT ' . implode(', ', $exprs) . ' FROM qm_char', $args) ?: [];
        $out = [];
        foreach (array_keys($exprs) as $slug) {
            $out[$slug] = (int) ($row[$slug] ?? 0);
        }
        return $cache = $out;
    }

    /** /tag/ ：标签总览 */
    public function tagIndex(): void
    {
        $groups = [];
        $defs = self::tagDefs();
        $charCounts = self::charTagCounts($defs);
        $nameCounts = self::tagCounts();
        foreach ($defs as $slug => $d) {
            if ($d['type'] === 'char') {
                $meta = ($charCounts[$slug] ?? 0) . ' 字';
            } else {
                $meta = ($nameCounts[$d['value']] ?? 0) . ' 个名字';
            }
            $groups[$d['group']][] = ['label' => $d['label'], 'url' => '/tag/' . rawurlencode($slug) . '/', 'meta' => $meta];
        }
        $items = [];
        foreach ($groups as $title => $list) {
            $items[] = ['title' => $title, 'items' => $list];
        }
        view('taxonomy/hub', [
            'title'    => '标签聚合_起名用字与名字标签交叉索引 · ' . app('name'),
            'desc'     => '按语义域、气质、名字标签三种口径聚合站内内容：标签页同时串起字库与名字库，是跨栏目检索的入口。',
            'keywords' => '起名用字标签,语义域,柔美字,刚健字,名字标签,标签聚合',
            'h1'       => '标签聚合',
            'lead'     => '标签是站内内容的交叉索引。同一个标签既能找到对应意象的字，也能找到带该标签的名字，'
                . '比按栏目逐层点进去更快。',
            'breadcrumb' => ['首页' => '/', '标签聚合' => '/tag/'],
            'groups'   => $items,
        ]);
    }

    /** /tag/{slug}/ ：标签详情 */
    public function tagShow(array $p): void
    {
        $slug = (string) ($p['slug'] ?? '');
        $defs = self::tagDefs();
        if (!isset($defs[$slug])) {
            $this->notFound();
            return;
        }
        $d = $defs[$slug];
        $base = '/tag/' . rawurlencode($slug) . '/';

        if ($d['type'] === 'char') {
            $chars = Db::all(!empty($d['where'])
                ? "SELECT * FROM qm_char WHERE {$d['where']} ORDER BY is_common DESC, kangxi_strokes, `char`"
                : "SELECT * FROM qm_char WHERE status = 1 AND {$d['field']} = ? ORDER BY is_common DESC, kangxi_strokes, `char`",
                empty($d['where']) ? [$d['value']] : []);
            $this->renderChars(
                $d['label'] . '起名用字',
                $d['desc'] . '共 ' . count($chars) . ' 个字。',
                $chars,
                $base,
                $this->tagRelated($slug),
                ['首页' => '/', '标签聚合' => '/tag/', $d['label'] => '']
            );
            return;
        }

        $like = '%' . $d['value'] . '%';
        // 总数直接取 tagCounts()（与 /tag/ 上显示的「N 个名字」同源，按标签精确命中），
        // 不再单独跑一次 `tags LIKE '%x%'` 全表扫描。
        // 已核对：站内 12 个名字标签下，精确命中与子串命中的计数完全一致，换过来数字不变。
        $total = (int) (self::tagCounts()[$d['value']] ?? 0);
        $page = page_no();
        $rows = Db::all(
            'SELECT id, name, pinyin, wuxing, score, culture, metaphysics, gender FROM qm_name
             WHERE tags LIKE ? ORDER BY score DESC, id ASC LIMIT ' . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE),
            [$like]
        );
        $h1 = $d['label'] . '的名字';
        $faq = self::faqFor($h1, 'name', $total);
        view('taxonomy/list', [
            'title'    => $h1 . '_带' . $d['label'] . '标签的宝宝名字 · ' . app('name'),
            'desc'     => $d['desc'] . '当前共 ' . $total . ' 个名字，每个名字给出八维评分明细与命理分、文化分双分参考。',
            'keywords' => $h1 . ',' . $d['label'] . '名字,带' . $d['label'] . '的宝宝名字',
            'h1'       => $h1,
            'lead'     => $d['desc'],
            'kind'       => 'name',
            'rows'       => $rows,
            'total'      => $total,
            'page'       => $page,
            'per'        => self::PER_PAGE,
            'base_url'   => $base,
            'faq'        => $faq,
            'jsonld'     => self::schemaFor($h1, $d['desc'], $faq),
            'related'    => $this->tagRelated($slug),
            'breadcrumb' => ['首页' => '/', '标签聚合' => '/tag/', $d['label'] => ''],
        ]);
    }

    /** 标签页的相关内链：同组其他标签 + 对应栏目 */
    private function tagRelated(string $slug): array
    {
        $defs = self::tagDefs();
        $group = $defs[$slug]['group'] ?? '';
        $out = [];
        foreach ($defs as $s => $d) {
            if ($s !== $slug && $d['group'] === $group) {
                $out[] = ['label' => $d['label'], 'url' => '/tag/' . rawurlencode($s) . '/'];
            }
            if (count($out) >= 8) {
                break;
            }
        }
        $out[] = ['label' => '全部标签', 'url' => '/tag/'];
        $out[] = ['label' => '汉字大全', 'url' => '/zidian/'];
        return $out;
    }

    // ---------------------------------------------------------------- 结构化数据

    /** 列表页 FAQ：内容同时可见地渲染在页面上，与 FAQPage 结构化数据保持一致 */
    public static function faqFor(string $h1, string $kind, int $total): array
    {
        $faq = [['q' => $h1 . '一共收录多少条？',
                 'a' => '本站当前共收录 ' . $total . ' 条与「' . $h1 . '」相关的记录，按常用度与康熙笔画排序。']];
        if ($kind === 'char') {
            $faq[] = ['q' => '判断一个字适不适合起名，要看哪几项？',
                'a' => '至少看四项：读音与姓氏连读是否拗口或谐音不雅、字义意象是否正向、五行属性是否补八字喜用、康熙笔画是否符合五格数理。只看其中一项容易偏。'];
            $faq[] = ['q' => '为什么这里的笔画和简体笔画不一样？',
                'a' => '本站笔画沿用康熙字典口径，艹按 6 画、氵按 4 画、钅按 8 画等，与简体笔画会有差异。五格数理用的就是这个口径。'];
            $faq[] = ['q' => '五行属性是按什么归类的？',
                'a' => '按部首归类，属学派相关约定，不同流派口径可能不同。本站的归类表在 bin/build_data.php 的 $radicalWx 中集中维护，可整体替换。'];
        } elseif ($kind === 'poem') {
            $faq[] = ['q' => '这些诗词出处是怎么核对的？',
                'a' => '每条出处都逐句核对原文，确认原句中确实含该字才收录；站内测试有对应断言，出处里没有该字的条目不会被写进来。'];
            $faq[] = ['q' => '出自诗词的名字一定更好吗？',
                'a' => '不一定。有出处说明用字经受过时间检验、意象清晰，但读音、五行与五格仍要单独判断，出处不能替代其余维度。'];
        } elseif ($kind === 'name') {
            $faq[] = ['q' => '标签是怎么打上的？',
                'a' => '由站内打分模型按阈值自动打标，例如五行补益指名字用字补到了八字喜用，五格大吉指五格数理落在吉数区间。标签可复算，不是人工标注。'];
            $faq[] = ['q' => '综合分高就一定是好名字吗？',
                'a' => '不是。综合分是八项加权的结果，其中「搭配」维度最能反映像不像真人取的名字，建议优先看搭配明细，不要只看总分。'];
        }
        $faq[] = ['q' => '这里的结论能当命理依据吗？',
            'a' => '不能。本站内容属民俗文化参考，五行喜用为简化模型估算，不构成命理结论、人生预测或任何决策依据。'];
        return $faq;
    }

    /** Article + FAQPage 结构化数据 */
    public static function schemaFor(string $h1, string $desc, array $faq): array
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $out = [[
            '@context'      => 'https://schema.org',
            '@type'         => 'Article',
            'headline'      => mb_substr($h1, 0, 110),
            'description'   => $desc,
            'inLanguage'    => 'zh-CN',
            'datePublished' => date('Y-m-d'),
            'dateModified'  => date('Y-m-d'),
            'publisher'     => ['@type' => 'Organization', 'name' => app('name'), 'url' => site_url()],
            'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => site_url(ltrim($path, '/'))],
        ]];
        if ($faq) {
            $out[] = [
                '@context'   => 'https://schema.org',
                '@type'      => 'FAQPage',
                'mainEntity' => array_map(static fn($f) => [
                    '@type'          => 'Question',
                    'name'           => $f['q'],
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f['a']],
                ], $faq),
            ];
        }
        return $out;
    }

    private function notFound(): void
    {
        http_response_code(404);
        view('errors/404', ['title' => '页面不存在']);
    }
}
