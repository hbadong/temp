<?php
/** 起名知识：列表、分类、详情 */
final class ArticleController
{
    /**
     * 知识文章的内容分类。
     * 键进数据库与 URL（/zhishi/c/{key}/），值用于展示。
     * 新增分类时，把文章的 category 改成这里的键即可，无需改模板。
     */
    public const CATEGORIES = [
        'mingli' => [
            'name' => '命理基础',
            'desc' => '八字怎么排、五行喜用怎么取、真太阳时为什么影响时柱——先把底层口径讲清楚，后面的判断才有依据。',
            'detail' => '这一组回答「底层怎么算」：年柱按立春换年还是元旦、月柱按节气还是农历月、时柱为什么要按出生地经度校正。这些口径一旦不同，同一个出生时间会排出不同的四柱，后面所有判断都跟着变。看这一组时建议配一本万年历，边看边对。',
        ],
        'shuli' => [
            'name' => '数理与笔画',
            'desc' => '五格、三才、81 数理各自的算法与出处，以及康熙笔画与简体笔画为什么不能混用。',
            'detail' => '数理是争议最大的一块：81 数理吉凶表在不同出版物之间就有版本差异，康熙笔画与简体笔画的取值也不统一。这一组不宣称哪一套是唯一标准，只把本站用的算式写清楚，让你能自己复核，也能理解为什么同一个名字在别的站分数不一样。',
        ],
        'yongzi' => [
            'name' => '用字避坑',
            'desc' => '生僻字、多音字、谐音歧义、网红高频字与撞名概率，取名时最容易踩的坑集中在这里。',
            'detail' => '取名最容易出问题的不是「寓意好不好」，而是「会不会被人念错、写错、起外号」。这一组按实际麻烦排序：谐音歧义最伤，多音字次之，生僻字影响登记与录入，网红高频字影响的是十年后的辨识度。每条都给出可操作的排查方法。',
        ],
        'shicao' => [
            'name' => '音形义与实操',
            'desc' => '读音好不好听、字形好不好写、姓氏怎么搭、评分每一项怎么读，以及从零开始的完整起名步骤。',
            'detail' => '从零开始的一整套流程：先定音（姓与名的声调怎么搭），再看形（笔画与结构是否失衡），然后核义（字义、出处、褒贬），最后读一遍完整评分的每一项。这一组适合已经知道大致方向、需要把细节敲定的人。',
        ],
    ];

    /** 各分类的文章数，列表页与分类页共用 */
    private function categoryCounts(): array
    {
        $out = [];
        foreach (Db::all('SELECT category, COUNT(*) c FROM qm_article WHERE status = 1 GROUP BY category') as $r) {
            $out[(string) $r['category']] = (int) $r['c'];
        }
        return $out;
    }

    public function index(): void
    {
        $page = page_no();
        $per = 12;
        $total = (int) Db::value('SELECT COUNT(*) FROM qm_article WHERE status = 1');
        $rows = Db::all(
            'SELECT id, slug, title, summary, category, created_at FROM qm_article WHERE status = 1
             ORDER BY id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per)
        );
        page_guard($total, $per);
        view('article/index', [
            'breadcrumb' => ['首页' => '/', '起名知识' => ''],
            'title'    => '起名知识_起名方法与用字讲究_取名常识 · ' . app('name'),
            'desc'     => '整理起名绕不开的方法与常识：八字喜用怎么看、五行与部首如何对应、五格数理的口径差异、音韵与字形的取舍，以及容易被忽略的登记与谐音问题。',
            'articles' => $rows,
            'page'     => $page,
            'pages'    => max(1, (int) ceil($total / $per)),
            'cats'     => self::CATEGORIES,
            'counts'   => $this->categoryCounts(),
        ]);
    }

    /** 分类页：/zhishi/c/{key}/ */
    public function category(array $params): void
    {
        $key = (string) ($params['key'] ?? '');
        if (!isset(self::CATEGORIES[$key])) {
            http_response_code(404);
            view('errors/404', ['title' => '分类不存在']);
            return;
        }
        $meta = self::CATEGORIES[$key];
        $page = page_no();
        $per = 12;
        $total = (int) Db::value('SELECT COUNT(*) FROM qm_article WHERE status = 1 AND category = ?', [$key]);
        $rows = Db::all(
            'SELECT id, slug, title, summary, category, created_at FROM qm_article
             WHERE status = 1 AND category = ? ORDER BY id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per),
            [$key]
        );
        page_guard($total, $per);
        view('article/category', [
            'breadcrumb' => ['首页' => '/', '起名知识' => 'zhishi/', $meta['name'] => ''],
            'title'    => $meta['name'] . '_起名知识分类 · ' . app('name'),
            'desc'     => $meta['desc'],
            'meta'     => $meta,
            'key'      => $key,
            'articles' => $rows,
            'page'     => $page,
            'pages'    => max(1, (int) ceil($total / $per)),
            'total'    => $total,
            'cats'     => self::CATEGORIES,
            'counts'   => $this->categoryCounts(),
        ]);
    }

    public function show(array $params): void
    {
        $row = Db::one('SELECT * FROM qm_article WHERE slug = ? AND status = 1', [$params['slug']]);
        if (!$row) {
            http_response_code(404);
            view('errors/404', ['title' => '文章不存在']);
            return;
        }
        view_bump('qm_article', (int) $row['id']);

        // 相关阅读优先同分类：同主题的内链比「最新几篇」更能留住读者，也更利于蜘蛛判断主题聚合
        $related = Db::all(
            'SELECT slug, title FROM qm_article WHERE status = 1 AND id <> ? AND category = ? ORDER BY id DESC LIMIT 6',
            [$row['id'], $row['category']]
        );
        if (count($related) < 4) {
            $related = Db::all(
                'SELECT slug, title FROM qm_article WHERE status = 1 AND id <> ? ORDER BY id DESC LIMIT 6',
                [$row['id']]
            );
        }

        $catKey = (string) ($row['category'] ?? '');
        view('article/show', [
            'title'   => $row['title'] . ' · ' . app('name'),
            'desc'    => $row['summary'],
            'row'     => $row,
            'related' => $related,
            'catName' => self::CATEGORIES[$catKey]['name'] ?? '',
            'catKey'  => isset(self::CATEGORIES[$catKey]) ? $catKey : '',
            'cats'    => self::CATEGORIES,
        ]);
    }
}
