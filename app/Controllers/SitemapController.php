<?php
/** 动态 sitemap.xml：覆盖静态栏目、字库、名字页与文章 */
final class SitemapController
{
    /** 把 created_at 归一成 YYYY-MM-DD，缺失时回落到当天 */
    private static function day(?string $ts): string
    {
        $t = $ts ? strtotime($ts) : false;
        return date('Y-m-d', $t ?: time());
    }

    /**
     * 构建期产物路径。
     *
     * sitemap 是**构建产物**，不是运行时计算：它的内容只在内容变化时变化，
     * 而每生成一次都要跑十几条 DISTINCT/全表查询并拼出上兆字符串（实测 0.577s，
     * 是次贵页面的 48 倍）。所以改由 bin 脚本在内容变更时生成一次，请求时直接读文件；
     * Web 服务器还会把 public/ 下的实体文件直接返回，连 PHP 都不进。
     */
    private const FILE = __DIR__ . '/../../public/sitemap.xml';

    public function xml(): void
    {
        header('Content-Type: application/xml; charset=utf-8');
        // 有构建期产物就直接吐；没有（新克隆、还没跑过 bin 脚本）回落现场生成
        if (self::hasPrebuilt()) {
            readfile(self::FILE);
            return;
        }
        echo self::build();
    }

    /** 构建期产物是否可用。残缺（写坏、被截断）一律视为不可用，回落现场生成。 */
    private static function hasPrebuilt(): bool
    {
        return is_file(self::FILE) && (int) @filesize(self::FILE) > 100;
    }

    /**
     * 生成 sitemap 全文。
     * base_url 未配置时用 HTTP_HOST 兜底，所以只能在 HTTP 请求里调用；
     * 构建期请用 write()（它会在 base_url 缺失时拒绝写入）。
     */
    public static function build(): string
    {
        ob_start();
        $base = rtrim(app('base_url', ''), '/');
        if ($base === '') {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $base = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
        }
        $urls = [];
        // /search/ 已由 robots 屏蔽且页面为 noindex，不再进 sitemap
        foreach (['', 'qiming/baobao/', 'qiming/bazi/', 'qiming/zhouyi/', 'ceshi/xingming/',
                  'zhishi/', 'mingzi/', 'chongming/'] as $p) {
            $urls[] = ['loc' => $base . '/' . $p, 'priority' => $p === '' ? '1.0' : '0.8',
                       'changefreq' => $p === '' ? 'daily' : 'weekly'];
        }
        // 方法与数据说明页：站内唯一讲清算法口径与边界的页面
        $urls[] = ['loc' => $base . '/about/', 'priority' => '0.5', 'changefreq' => 'monthly'];
        $urls[] = ['loc' => $base . '/about/compare/', 'priority' => '0.5', 'changefreq' => 'monthly'];
        // SEO 矩阵栏目页：栏目入口 + 各分面，构成可收录的内链骨架
        foreach (['zidian/', 'zidian/juhe/', 'tag/', 'xingshi/', 'shici/', 'shengxiao/', 'wuxing/', 'paihang/',
                  'xiaoming/', 'wangming/', 'youximing/', 'chongwuming/', 'yingwenming/', 'gongsi/', 'dianpu/', 'pinpai/'] as $p) {
            $urls[] = ['loc' => $base . '/' . $p, 'priority' => '0.9', 'changefreq' => 'weekly'];
        }
        foreach (TaxonomyController::WUXING as $w) {
            $urls[] = ['loc' => $base . '/zidian/wuxing/' . rawurlencode($w) . '/', 'priority' => '0.8', 'changefreq' => 'monthly'];
            $urls[] = ['loc' => $base . '/wuxing/' . rawurlencode($w) . '/', 'priority' => '0.8', 'changefreq' => 'monthly'];
        }
        foreach (TaxonomyController::SHENGXIAO as $s) {
            $urls[] = ['loc' => $base . '/shengxiao/' . rawurlencode($s) . '/', 'priority' => '0.8', 'changefreq' => 'monthly'];
        }
        foreach (TaxonomyController::POEM_CATS as $c) {
            $urls[] = ['loc' => $base . '/shici/' . rawurlencode($c) . '/', 'priority' => '0.8', 'changefreq' => 'monthly'];
        }
        // 泛名字与商业起名：二级分面 + 分页（分页最多提交 8 页，避免薄页堆积）
        $brandLines = [
            'xiaoming'    => WordSmith::XM_SEX,
            'wangming'    => array_keys(WordSmith::MOD_STYLE),
            'youximing'   => array_keys(WordSmith::GAME_ROLE),
            'chongwuming' => WordSmith::PET_TYPE,
            'gongsi'      => array_keys(WordSmith::HANGYE),
            'dianpu'      => array_keys(WordSmith::HANGYE),
            'pinpai'      => array_keys(WordSmith::HANGYE),
        ];
        $poolMap = [
            'xiaoming' => 'xiaomingPool', 'wangming' => 'wangmingPool', 'youximing' => 'youximingPool',
            'chongwuming' => 'chongwumingPool', 'gongsi' => 'gongsiPool',
            'dianpu' => 'dianpuPool', 'pinpai' => 'pinpaiPool',
        ];
        foreach ($brandLines as $line => $facets) {
            foreach ($facets as $f) {
                $path = '/' . $line . '/' . rawurlencode($f) . '/';
                $urls[] = ['loc' => $base . $path, 'priority' => '0.7', 'changefreq' => 'weekly'];
                $pages = (int) ceil(count(WordSmith::{$poolMap[$line]}($f)) / 60);
                for ($n = 2; $n <= min($pages, 8); $n++) {
                    $urls[] = ['loc' => $base . $path . '?page=' . $n, 'priority' => '0.5', 'changefreq' => 'weekly'];
                }
            }
        }
        // 英文名：入口 + 首字母 + 性别 + 拼音署名
        $urls[] = ['loc' => $base . '/yingwenming/', 'priority' => '0.8', 'changefreq' => 'monthly'];
        $urls[] = ['loc' => $base . '/yingwenming/pinyin/', 'priority' => '0.6', 'changefreq' => 'yearly'];
        foreach (['male', 'female'] as $sx) {
            $urls[] = ['loc' => $base . '/yingwenming/' . $sx . '/', 'priority' => '0.7', 'changefreq' => 'monthly'];
            $pages = (int) ceil(count(WordSmith::englishPool($sx)) / 60);
            for ($n = 2; $n <= min($pages, 8); $n++) {
                $urls[] = ['loc' => $base . '/yingwenming/' . $sx . '/?page=' . $n, 'priority' => '0.5', 'changefreq' => 'monthly'];
            }
        }
        foreach (range('A', 'Z') as $L) {
            $urls[] = ['loc' => $base . '/yingwenming/' . $L . '/', 'priority' => '0.6', 'changefreq' => 'monthly'];
        }
        // 商标：入口 + 45 个尼斯分类
        $urls[] = ['loc' => $base . '/shangbiao/', 'priority' => '0.8', 'changefreq' => 'monthly'];
        foreach (array_keys(WordSmith::NICE) as $cls) {
            $urls[] = ['loc' => $base . '/shangbiao/' . $cls . '/', 'priority' => '0.7', 'changefreq' => 'monthly'];
        }
        foreach (TaxonomyController::JIEGOU as $j) {
            $urls[] = ['loc' => $base . '/zidian/jiegou/' . rawurlencode($j) . '/', 'priority' => '0.7', 'changefreq' => 'monthly'];
        }
        foreach (array_keys(TaxonomyController::tagDefs()) as $t) {
            $urls[] = ['loc' => $base . '/tag/' . rawurlencode($t) . '/', 'priority' => '0.7', 'changefreq' => 'weekly'];
        }
        foreach (Db::all('SELECT DISTINCT radical_key FROM qm_char WHERE status = 1') as $r) {
            $urls[] = ['loc' => $base . '/zidian/bushou/' . rawurlencode($r['radical_key']) . '/', 'priority' => '0.7', 'changefreq' => 'monthly'];
        }
        foreach (Db::all('SELECT DISTINCT kangxi_strokes s FROM qm_char WHERE status = 1') as $r) {
            $urls[] = ['loc' => $base . '/zidian/bihua/' . (int) $r['s'] . '/', 'priority' => '0.7', 'changefreq' => 'monthly'];
        }
        $initials = [];
        foreach (Db::all('SELECT pinyin FROM qm_char WHERE status = 1') as $r) {
            $i = TaxonomyController::pinyinInitial((string) $r['pinyin']);
            if ($i !== '') {
                $initials[$i] = true;
            }
        }
        ksort($initials);
        foreach (array_keys($initials) as $i) {
            $urls[] = ['loc' => $base . '/zidian/pinyin/' . $i . '/', 'priority' => '0.7', 'changefreq' => 'monthly'];
        }
        foreach (Db::all('SELECT `char`, created_at FROM qm_char WHERE status = 1') as $r) {
            $urls[] = ['loc' => $base . '/zi/' . rawurlencode($r['char']) . '/', 'priority' => '0.6',
                       'lastmod' => self::day($r['created_at']), 'changefreq' => 'monthly'];
        }
        // 姓氏页
        foreach (Db::all('SELECT surname, created_at FROM qm_surname ORDER BY id') as $r) {
            $urls[] = ['loc' => $base . '/xingshi/' . rawurlencode($r['surname']) . '/', 'priority' => '0.7',
                       'lastmod' => self::day($r['created_at']), 'changefreq' => 'monthly'];
        }
        // 名字详情页：只收索引页（/mingzi/ 列表），逐条 URL 用分片 sitemap 承载
        foreach (Db::all('SELECT id, created_at FROM qm_name ORDER BY id LIMIT 40000') as $r) {
            $urls[] = ['loc' => $base . '/mingzi/' . $r['id'] . '/', 'priority' => '0.7',
                       'lastmod' => self::day($r['created_at'])];
        }
        // 知识分类页：四个分类各一个入口，蜘蛛按主题聚合抓取，长尾覆盖比只收列表页更宽
        foreach (ArticleController::CATEGORIES as $key => $meta) {
            $urls[] = ['loc' => $base . '/zhishi/c/' . $key . '/', 'priority' => '0.6', 'changefreq' => 'weekly'];
        }
        foreach (Db::all('SELECT slug, created_at FROM qm_article WHERE status = 1') as $r) {
            $urls[] = ['loc' => $base . '/zhishi/' . rawurlencode($r['slug']) . '/', 'priority' => '0.6',
                       'lastmod' => self::day($r['created_at'])];
        }
        // ---- 年份层：2026年宝宝取名 / 2026年男宝宝取名 ----
        $urls[] = ['loc' => $base . '/nianfen/', 'priority' => '0.8', 'changefreq' => 'monthly'];
        foreach (TaxonomyController::YEARS as $y) {
            $urls[] = ['loc' => $base . '/nianfen/' . $y . '/', 'priority' => '0.8', 'changefreq' => 'monthly'];
            foreach (['男宝', '女宝'] as $g) {
                $urls[] = ['loc' => $base . '/nianfen/' . $y . '/' . rawurlencode($g) . '/',
                           'priority' => '0.6', 'changefreq' => 'monthly'];
            }
        }

        // ---- 字典分面补全：字义 / 意象 / 气质 / 性别 / 年代 / 网红字 ----
        foreach (TaxonomyController::SEMANTIC as $d) {
            $urls[] = ['loc' => $base . '/zidian/yuyi/' . rawurlencode($d) . '/', 'priority' => '0.7', 'changefreq' => 'monthly'];
        }
        foreach (TaxonomyController::IMAGERY as $i) {
            $urls[] = ['loc' => $base . '/zidian/yixiang/' . rawurlencode($i) . '/', 'priority' => '0.6', 'changefreq' => 'monthly'];
        }
        foreach (TaxonomyController::TONE as $t) {
            $urls[] = ['loc' => $base . '/zidian/shengdiao/' . rawurlencode($t) . '/', 'priority' => '0.6', 'changefreq' => 'monthly'];
        }
        foreach (array_keys(TaxonomyController::GENDER_FACET) as $gk) {
            $urls[] = ['loc' => $base . '/zidian/xingbie/' . $gk . '/', 'priority' => '0.6', 'changefreq' => 'monthly'];
        }
        foreach (array_keys(TaxonomyController::ERA) as $ek) {
            $urls[] = ['loc' => $base . '/zidian/niandai/' . $ek . '/', 'priority' => '0.5', 'changefreq' => 'monthly'];
        }
        $urls[] = ['loc' => $base . '/zidian/wanghong/', 'priority' => '0.6', 'changefreq' => 'monthly'];

        // ---- 生肖 / 五行的性别子页 ----
        foreach (TaxonomyController::SHENGXIAO as $sx) {
            foreach (['男宝', '女宝'] as $g) {
                $urls[] = ['loc' => $base . '/shengxiao/' . rawurlencode($sx) . '/' . rawurlencode($g) . '/',
                           'priority' => '0.6', 'changefreq' => 'monthly'];
            }
        }
        foreach (TaxonomyController::WUXING as $w) {
            foreach (['男宝', '女宝'] as $g) {
                $urls[] = ['loc' => $base . '/wuxing/' . rawurlencode($w) . '/' . rawurlencode($g) . '/',
                           'priority' => '0.6', 'changefreq' => 'monthly'];
            }
        }

        // ---- 姓氏组合分面：姓氏 × 性别 / 生肖 / 五行 ----
        // 这三个分面各自有独立的筛选依据（性别、生肖宜用字根、五行归属），
        // 输出的是不同名字集合，不是同一批名字换标题。
        foreach (Db::all('SELECT surname FROM qm_surname ORDER BY id') as $r) {
            $sn = rawurlencode($r['surname']);
            foreach (['男宝', '女宝'] as $g) {
                $urls[] = ['loc' => $base . '/xingshi/' . $sn . '/' . rawurlencode($g) . '/',
                           'priority' => '0.6', 'changefreq' => 'monthly'];
            }
            foreach (TaxonomyController::WUXING as $w) {
                $urls[] = ['loc' => $base . '/xingshi/' . $sn . '/' . rawurlencode($w . '行') . '/',
                           'priority' => '0.5', 'changefreq' => 'monthly'];
            }
            foreach (TaxonomyController::SHENGXIAO as $sx) {
                // 整段编码：'属' 此前漏编码，会往 <loc> 里塞原始中文，违反 sitemap 协议
                $urls[] = ['loc' => $base . '/xingshi/' . $sn . '/' . rawurlencode('属' . $sx) . '/',
                           'priority' => '0.5', 'changefreq' => 'monthly'];
            }
        }

        echo '<?xml version="1.0" encoding="UTF-8"?>', "\n";
        echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', "\n";
        foreach ($urls as $u) {
            echo "  <url><loc>", htmlspecialchars($u['loc'], ENT_XML1), "</loc>";
            if (!empty($u['lastmod'])) {
                echo "<lastmod>", $u['lastmod'], "</lastmod>";
            }
            if (!empty($u['changefreq'])) {
                echo "<changefreq>", $u['changefreq'], "</changefreq>";
            }
            echo "<priority>", $u['priority'], "</priority></url>\n";
        }
        echo '</urlset>';
        return ob_get_clean();
    }

    /**
     * 构建期写产物。
     *
     * base_url 未配置时**拒绝写入**：CLI 下没有 HTTP_HOST，写出来的会是一整份
     * http://localhost 链接，比没有产物更糟（会被搜索引擎整份收走）。
     *
     * @return array{ok:bool,reason?:string,bytes?:int,urls?:int,file?:string}
     */
    public static function write(): array
    {
        if (rtrim(app('base_url', ''), '/') === '') {
            // 拒绝写入时如果已经有旧产物，必须说清楚：旧产物不会失效，会继续被使用。
            // 重建内容却忘了配 base_url 时，线上就是「新内容 + 旧 sitemap」，而且没有任何报错。
            $stale = is_file(self::FILE)
                ? '；且 public/sitemap.xml 存在旧产物、会继续被使用，它可能已经过期——请配置 QM_BASE_URL 后重跑'
                : '';
            return ['ok' => false, 'reason' => 'base_url 未配置，跳过预生成（避免写入 localhost 链接）' . $stale];
        }
        $xml = self::build();
        $dir = dirname(self::FILE);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return ['ok' => false, 'reason' => '目录不可写：' . $dir];
        }
        // 先写临时文件再改名：避免请求正好读到写了一半的产物
        $tmp = self::FILE . '.tmp';
        if (@file_put_contents($tmp, $xml, LOCK_EX) === false || !@rename($tmp, self::FILE)) {
            @unlink($tmp);
            return ['ok' => false, 'reason' => '写入失败：' . self::FILE];
        }
        return ['ok' => true, 'bytes' => strlen($xml), 'urls' => substr_count($xml, '<url>'), 'file' => self::FILE];
    }
}
