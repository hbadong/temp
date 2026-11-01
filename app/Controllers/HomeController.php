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
        $stats = [
            'chars'    => (int) Db::value('SELECT COUNT(*) FROM qm_char WHERE status = 1'),
            'poems'    => (int) Db::value('SELECT COUNT(*) FROM qm_poem'),
            'names'    => (int) Db::value('SELECT COUNT(*) FROM qm_name'),
            'surnames' => (int) Db::value('SELECT COUNT(*) FROM qm_surname'),
        ];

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

        view('home/index', [
            'title'       => app('name') . ' · ' . app('slogan'),
            'stats'       => $stats,
            'chars'       => $chars,
            'articles'    => $articles,
            'today'       => $today,
            'hotNames'    => $hotNames,
            'hotSurnames' => self::HOT_SURNAMES,
            'hotChars'    => $hotChars,
        ]);
    }
}
