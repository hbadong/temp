<?php
final class HomeController
{
    /** 百家姓高频前 24，用于「热门姓氏」直达入口（点击带姓氏进表单） */
    private const HOT_SURNAMES = [
        '王', '李', '张', '刘', '陈', '杨', '黄', '赵',
        '吴', '周', '徐', '孙', '马', '朱', '胡', '郭',
        '何', '林', '罗', '郑', '梁', '谢', '宋', '唐',
    ];

    /** 字库中的高频起名用字，用于公告条热搜 */
    private const HOT_CHARS = ['梓', '涵', '沐', '瑞', '玥', '宸', '妍', '轩'];

    public function index(): void
    {
        // 首页是全站入口，这几条 COUNT(*) 每次请求都要全表扫描（NFS 上单条约 0.1s）。
        // 数值 10 分钟内不会变，缓存一下；缓存不可用时自动回落实时统计。
        $stats = cache_remember('home_stats', 600, static fn(): array => [
            'chars'    => (int) Db::value('SELECT COUNT(*) FROM qm_char WHERE status = 1'),
            'poems'    => (int) Db::value('SELECT COUNT(*) FROM qm_poem'),
            'names'    => (int) Db::value('SELECT COUNT(*) FROM qm_name'),
            'surnames' => (int) Db::value('SELECT COUNT(*) FROM qm_surname'),
        ]);

        // 首页展示：按五行分组的常用字
        $chars = Db::all("SELECT `char`, pinyin, wuxing, meaning FROM qm_char
                          WHERE status = 1 AND is_common = 1 ORDER BY " . sql_rand() . " LIMIT 24");
        $articles = Db::all("SELECT slug, title, summary FROM qm_article WHERE status = 1 ORDER BY id DESC LIMIT 5");
        $today = Almanac::day(date('Y-m-d'));

        // 高分好名：取评分最高的双字名，用于「热门推荐」
        $hotNames = Db::all("SELECT id, name, pinyin, gender, wuxing, score, summary
                             FROM qm_name WHERE score >= 90
                             ORDER BY score DESC, id ASC LIMIT 12");

        // 只保留字库里确实收录的热门字，避免出现死链
        $hotChars = [];
        if (self::HOT_CHARS) {
            $in = implode(',', array_fill(0, count(self::HOT_CHARS), '?'));
            $rows = Db::all("SELECT `char` FROM qm_char WHERE status = 1 AND `char` IN ($in)", self::HOT_CHARS);
            $have = array_column($rows, 'char');
            foreach (self::HOT_CHARS as $c) {
                if (in_array($c, $have, true)) { $hotChars[] = $c; }
            }
        }

        // ---- 全站索引：把各层内容铺到首页 ----
        // 首页出链密度是收录速度的关键变量。头部起名站的首页普遍把姓氏、字目、
        // 高分名字与各分面入口直接铺开（数千条直链），让爬虫一次抓取就能覆盖主要层级，
        // 不必靠逐层点击。这里按同一思路做「全站索引」，每块都指向真实可访问的页面。
        $indexSurnames = Db::all('SELECT surname, pinyin FROM qm_surname ORDER BY strokes, surname');
        // 汉字索引只铺频次最高的 80 个字。全量 813 字已由 /zidian/juhe/ 一页覆盖，
        // 首页再重复铺一遍只会摊薄首页权重，抓取路径并不会因此变短。
        $indexChars = Db::all('SELECT `char`, pinyin, wuxing FROM qm_char WHERE status = 1
                               ORDER BY freq DESC, kangxi_strokes, `char` LIMIT 80');
        $indexNames = Db::all('SELECT id, name, gender, score FROM qm_name
                               ORDER BY score DESC, id ASC LIMIT 240');
        $indexTags = array_keys(TaxonomyController::tagDefs());

        // 分面入口：字典 6 维 + 名字 4 维，逐条给出可点链接
        $indexFacets = [];
        foreach (TaxonomyController::WUXING as $w) {
            $indexFacets['五行用字'][] = ['label' => $w . '行', 'url' => '/zidian/wuxing/' . rawurlencode($w) . '/'];
        }
        foreach (TaxonomyController::SEMANTIC as $d) {
            $indexFacets['字义分面'][] = ['label' => $d . '字', 'url' => '/zidian/yuyi/' . rawurlencode($d) . '/'];
        }
        foreach (TaxonomyController::IMAGERY as $i) {
            $indexFacets['意象分面'][] = ['label' => $i, 'url' => '/zidian/yixiang/' . rawurlencode($i) . '/'];
        }
        foreach (TaxonomyController::TONE as $t) {
            $indexFacets['气质分面'][] = ['label' => $t . '字', 'url' => '/zidian/shengdiao/' . rawurlencode($t) . '/'];
        }
        foreach (TaxonomyController::GENDER_FACET as $gk => $gl) {
            $indexFacets['性别分面'][] = ['label' => $gl, 'url' => '/zidian/xingbie/' . $gk . '/'];
        }
        foreach (TaxonomyController::ERA as $ek => $el) {
            $indexFacets['年代分面'][] = ['label' => $el, 'url' => '/zidian/niandai/' . $ek . '/'];
        }
        $indexFacets['其他字典分面'][] = ['label' => '网红字', 'url' => '/zidian/wanghong/'];
        foreach (TaxonomyController::JIEGOU as $j) {
            $indexFacets['字形结构'][] = ['label' => $j . '结构', 'url' => '/zidian/jiegou/' . rawurlencode($j) . '/'];
        }
        foreach (TaxonomyController::SHENGXIAO as $s) {
            $indexFacets['生肖分面'][] = ['label' => '属' . $s, 'url' => '/shengxiao/' . rawurlencode($s) . '/'];
        }
        foreach (TaxonomyController::YEARS as $y) {
            $indexFacets['年份分面'][] = ['label' => $y . '年', 'url' => '/nianfen/' . $y . '/'];
        }
        foreach (TaxonomyController::POEM_CATS as $pc) {
            $indexFacets['诗词分面'][] = ['label' => $pc, 'url' => '/shici/' . rawurlencode($pc) . '/'];
        }
        foreach (array_keys(WordSmith::NICE) as $cls) {
            $indexFacets['商标类别'][] = ['label' => $cls . '类', 'url' => '/shangbiao/' . $cls . '/'];
        }
        foreach ($indexTags as $t) {
            $indexFacets['标签分面'][] = ['label' => $t, 'url' => '/tag/' . rawurlencode($t) . '/'];
        }

        view('home/index', [
            'title'       => app('name') . ' · ' . app('slogan'),
            'stats'       => $stats,
            'chars'       => $chars,
            'articles'    => $articles,
            'today'       => $today,
            'hotNames'    => $hotNames,
            'hotSurnames' => self::HOT_SURNAMES,
            'hotChars'    => $hotChars,
            'indexSurnames' => $indexSurnames,
            'indexChars'    => $indexChars,
            'indexNames'    => $indexNames,
            'indexFacets'   => $indexFacets,
        ]);
    }
}
