<?php
/**
 * 泛名字（小名 / 网名 / 游戏名 / 宠物名 / 英文名 / 拼音署名）
 * 与商业起名（公司 / 店铺 / 品牌 / 商标）。
 *
 * 每条线都是「入口页 + 二级分面 + 分页」三级结构，候选由 WordSmith 确定性生成。
 */
final class BrandController
{
    private const PER = 60;

    /** 各条线配置。facets 为该线的二级分面取值，pool 为 WordSmith 的候选池方法名。 */
    private static function meta(): array
    {
        return [
            'xiaoming' => [
                'name' => '小名乳名', 'facets' => WordSmith::XM_SEX, 'facetTitle' => '按性别',
                'pool' => 'xiaomingPool',
                'h1' => '小名乳名大全', 'fh1' => '%s小名乳名大全',
                'title' => '小名乳名大全_叠字小名与乳名推荐 · ',
                'desc' => '按叠字、小X、阿X、儿尾四种构词方式生成的小名乳名候选，取字全部来自站内汉字库。',
                'lead' => '小名只用来叫，不上户口，所以规则和大名完全不同：音节越短越好、叠字最讨喜、寓意反而是次要的。'
                    . '下面按叠字、小X、阿X、儿尾四种构词方式列出候选。',
            ],
            'wangming' => [
                'name' => '网名', 'facets' => array_keys(WordSmith::MOD_STYLE), 'facetTitle' => '按风格',
                'pool' => 'wangmingPool',
                'h1' => '网名大全', 'fh1' => '%s网名大全',
                'title' => '网名大全_好听的网名推荐与取字依据 · ',
                'desc' => '按古风、清新、简约、飒爽四种风格生成的网名候选，取字来自站内字库的天象、水文、草木等意象域。',
                'lead' => '网名和真名的取舍标准不一样：真名求稳，网名求辨识度。'
                    . '下面按四种风格分别生成——修饰字加意象字（听雨、望月），以及两个同域意象字并列（云舒、秋澄）。',
            ],
            'youximing' => [
                'name' => '游戏名', 'facets' => array_keys(WordSmith::GAME_ROLE), 'facetTitle' => '按职业方向',
                'pool' => 'youximingPool',
                'h1' => '游戏名大全', 'fh1' => '%s向游戏名大全',
                'title' => '游戏名大全_游戏角色名推荐与取字依据 · ',
                'desc' => '按剑客、术士、游侠、将军四个职业方向生成的游戏名候选，取字来自站内字库的刚健语义域。',
                'lead' => '游戏名要比网名更外放。这里按四个职业方向取字，每个方向对应一组语义域，'
                    . '再按双字组合与「单字+后缀」两种结构生成。',
            ],
            'chongwuming' => [
                'name' => '宠物名', 'facets' => WordSmith::PET_TYPE, 'facetTitle' => '按命名方式',
                'pool' => 'chongwumingPool',
                'h1' => '宠物名大全', 'fh1' => '%s宠物名大全',
                'title' => '宠物名大全_猫咪狗狗名字推荐与命名方式 · ',
                'desc' => '按叠字型、食物型、可爱型、外形型、帅气型、英文型六种命名方式整理的宠物名，'
                    . '共 170 个公开列表中反复出现的常用名，另附字库生成候选。',
                'lead' => '宠物名看重的是叫起来顺口、音节短。本栏目收录 170 个公开宠物名列表里反复出现的常见叫法，'
                    . '按六种命名方式分类；另有一组「字库型」由站内汉字库按规则生成，作为补充。',
            ],
            'gongsi' => [
                'name' => '公司起名', 'facets' => array_keys(WordSmith::HANGYE), 'facetTitle' => '按行业',
                'pool' => 'gongsiPool',
                'h1' => '公司起名', 'fh1' => '%s公司起名',
                'title' => '公司起名_字号加行业词加组织形式的命名参考 · ',
                'desc' => '按「字号 + 行业词 + 组织形式」结构生成的公司名候选，覆盖 16 个行业。',
                'lead' => '公司名的法定结构是「字号 + 行业 + 组织形式」，其中只有字号是真正要取的。'
                    . '下面按 16 个行业分别生成候选，每个行业对应一组取字语义域。',
            ],
            'dianpu' => [
                'name' => '店铺起名', 'facets' => array_keys(WordSmith::HANGYE), 'facetTitle' => '按行业',
                'pool' => 'dianpuPool',
                'h1' => '店铺起名', 'fh1' => '%s店铺起名',
                'title' => '店铺起名_字号加业态后缀的店名参考 · ',
                'desc' => '按「字号 + 业态后缀」结构生成的店铺名候选，覆盖 16 个行业。',
                'lead' => '店铺招牌比公司名自由，没有必须包含行业词的硬性要求，所以结构上只做「字号 + 业态后缀」，'
                    . '重点是招牌上的辨识度。',
            ],
            'pinpai' => [
                'name' => '品牌起名', 'facets' => array_keys(WordSmith::HANGYE), 'facetTitle' => '按行业',
                'pool' => 'pinpaiPool',
                'h1' => '品牌起名', 'fh1' => '%s品牌起名',
                'title' => '品牌起名_两字品牌名推荐与取字依据 · ',
                'desc' => '从德行、才学、玉石、金器、天象、山石、宫室等大气语义域取字组合的两字品牌名候选。',
                'lead' => '品牌名的核心是短、好记、能做标识。这里只做两字字号，取字限定在大气语义域内。'
                    . '商标近似检索不在本站能力范围内，定名前需另行查询。',
            ],
        ];
    }

    /** /{line}/ 与 /{line}/{facet}/ */
    public function line(array $p): void
    {
        $line = (string) ($p['line'] ?? '');
        $facet = rawurldecode((string) ($p['facet'] ?? ''));
        $all = self::meta();
        if (!isset($all[$line])) {
            $this->notFound();
            return;
        }
        $m = $all[$line];

        // 品牌/公司/店铺的分面是行业；未给分面时默认第一个行业，但入口页要展示全部分面
        if ($facet !== '' && !in_array($facet, $m['facets'], true)) {
            $this->notFound();
            return;
        }
        $isHub = ($facet === '');
        $displayTotal = 0;
        $hubNote = '';

        if ($isHub) {
            // 入口页是 hub：各分面各取若干条做预览，不铺全量列表。
            // 否则入口页的第一页会与某个分面页逐行重复，形成站内重复内容。
            $perFacet = max(2, (int) floor(30 / max(1, count($m['facets']))));
            $rows = [];
            foreach ($m['facets'] as $f) {
                $sub = WordSmith::{$m['pool']}($f);
                $displayTotal += count($sub);
                $rows = array_merge($rows, array_slice($sub, 0, $perFacet));
            }
            $rows = array_slice($rows, 0, 30);
            $hubNote = ' 全站共 ' . $displayTotal . ' 条候选，下面从每个分面各取 ' . $perFacet . ' 条做预览，完整列表见下方分面入口。';
        } else {
            $rows = WordSmith::{$m['pool']}($facet);
            $displayTotal = count($rows);
        }

        $h1 = $facet === '' ? $m['h1'] : sprintf($m['fh1'], $facet);
        $lead = $m['lead'] . $hubNote;
        if ($line === 'chongwuming') {
            $petSrc = WordSmith::petData()['_sources'] ?? [];
            $petNote = $facet !== '' && $facet !== '字库型'
                ? (WordSmith::petData()['categories'][$facet]['note'] ?? '')
                : '';
            if ($petNote !== '') {
                $lead .= ' ' . $petNote;
            }
        }

        $facets = [];
        foreach ($m['facets'] as $f) {
            $facets[] = ['label' => $f, 'url' => '/' . $line . '/' . rawurlencode($f) . '/', 'active' => $f === $facet];
        }

        $this->render($line, $h1, $lead, $rows, [
            'title'      => ($facet === '' ? $m['title'] : $h1 . '_' . $m['name'] . '推荐 · ') . app('name'),
            'desc'       => ($facet === '' ? $m['desc'] : $h1 . '：' . $m['desc']),
            'keywords'   => $h1 . ',' . $h1 . '推荐,' . $h1 . '怎么取',
            'base_url'   => '/' . $line . '/' . ($facet !== '' ? rawurlencode($facet) . '/' : ''),
            'facet_title' => $m['facetTitle'],
            'facets'     => $facets,
            'facet_base' => '/' . $line . '/',
            'preview'    => $isHub,
            'sources'    => $line === 'chongwuming' ? (WordSmith::petData()['_sources'] ?? []) : [],
            'breadcrumb' => $facet === ''
                ? ['首页' => '/', $m['h1'] => '']
                : ['首页' => '/', $m['h1'] => '/' . $line . '/', $facet => ''],
        ]);
    }

    // ---------------------------------------------------------------- 英文名

    /** /yingwenming/ ：英文名入口 */
    public function englishHub(): void
    {
        $d = WordSmith::english();
        $male = count($d['male'] ?? []);
        $female = count($d['female'] ?? []);
        $initials = WordSmith::englishInitials();
        $facets = [];
        foreach ($initials as $L => $n) {
            $facets[] = ['label' => $L, 'url' => '/yingwenming/' . $L . '/', 'meta' => $n . ' 个'];
        }
        $sexFacets = [
            ['label' => '男名', 'url' => '/yingwenming/male/', 'meta' => $male . ' 个'],
            ['label' => '女名', 'url' => '/yingwenming/female/', 'meta' => $female . ' 个'],
        ];
        $faq = $this->faqFor('english', '英文名', $male + $female);
        view('brand/english_hub', [
            'title'      => '英文名大全_英文名列表与选名规则 · ' . app('name'),
            'desc'       => '收录 ' . ($male + $female) . ' 个英文名，可按首字母 A–Z 与性别筛选，并说明选英文名时的读音、性别倾向与署名规范。',
            'keywords'   => '英文名,英文名大全,英文名推荐,好听英文名,英文名怎么选',
            'h1'         => '英文名大全',
            'lead'       => '本栏目收录 ' . ($male + $female) . ' 个英文名（男名 ' . $male . ' 个、女名 ' . $female . ' 个，'
                . '其中 ' . count(array_intersect($d['male'] ?? [], $d['female'] ?? [])) . ' 个两性通用），'
                . '可按首字母与性别筛选。数据来自公开的英文名列表，授权为 PDDL 1.0 / CC0 1.0（公有领域奉献）。',
            'boundary'   => '需要说明的是：这份数据只含名字拼写与性别归属，**不含语源与含义**。'
                . '本站没有引入带词源的英文名资料，所以页面上不会给出「源自拉丁语，意为光明」这类释义——'
                . '要查词源请另行参考专门的英文名资料。',
            'initials'   => $facets,
            'sexes'      => $sexFacets,
            'faq'        => $faq,
            'jsonld'     => TaxonomyController::schemaFor('英文名大全', '英文名列表与选名规则。', $faq),
            'related'    => $this->siblingLinks('yingwenming'),
            'breadcrumb' => ['首页' => '/', '英文名大全' => ''],
        ]);
    }

    /** /yingwenming/{facet}/ ：首字母或性别分面 */
    public function englishFacet(array $p): void
    {
        $facet = rawurldecode((string) ($p['facet'] ?? ''));
        $sex = '';
        $initial = '';
        if (in_array($facet, ['male', 'female'], true)) {
            $sex = $facet;
        } elseif (preg_match('/^[A-Za-z]$/', $facet)) {
            $initial = strtoupper($facet);
        } else {
            $this->notFound();
            return;
        }
        $rows = WordSmith::englishPool($sex, $initial);
        $h1 = $sex !== ''
            ? ($sex === 'male' ? '英文男名大全' : '英文女名大全')
            : '英文名 ' . $initial . ' 开头';
        $lead = $sex !== ''
            ? '本页列出全部标记为' . ($sex === 'male' ? '男名' : '女名') . '的英文名，按字母顺序排列。'
                . '性别归属来自公开英文名列表的原始标注，实际使用中不少名字两性通用。'
            : '本页列出首字母为 ' . $initial . ' 的英文名，按字母顺序排列。首字母可以与中文名拼音呼应，便于对外称呼。';

        $facets = [];
        foreach (WordSmith::englishInitials() as $L => $n) {
            $facets[] = ['label' => $L, 'url' => '/yingwenming/' . $L . '/', 'active' => $L === $initial];
        }
        $facets[] = ['label' => '男名', 'url' => '/yingwenming/male/', 'active' => $sex === 'male'];
        $facets[] = ['label' => '女名', 'url' => '/yingwenming/female/', 'active' => $sex === 'female'];

        $faq = $this->faqFor('english', $h1, count($rows));
        $this->render('yingwenming', $h1, $lead, $rows, [
            'title'      => $h1 . '_英文名列表 · ' . app('name'),
            'desc'       => $h1 . '：共 ' . count($rows) . ' 个，按字母顺序排列。数据来自公开英文名列表（PDDL 1.0 / CC0 1.0），仅含拼写与性别归属。',
            'keywords'   => $h1 . ',英文名列表,英文名推荐',
            'base_url'   => '/yingwenming/' . rawurlencode($facet) . '/',
            'facet_title' => '按首字母与性别',
            'facets'     => $facets,
            'facet_base' => '/yingwenming/',
            'faq'        => $faq,
            'jsonld'     => TaxonomyController::schemaFor($h1, $h1 . '英文名列表。', $faq),
            'breadcrumb' => ['首页' => '/', '英文名大全' => '/yingwenming/', $h1 => ''],
        ]);
    }

    /** /yingwenming/pinyin/ ：拼音署名工具 */
    public function pinyinTool(): void
    {
        $surname = trim((string) ($_GET['surname'] ?? ''));
        $given = trim((string) ($_GET['given'] ?? ''));
        $rows = [];
        $err = '';
        if ($surname !== '' || $given !== '') {
            if (!preg_match('/^[\x{4e00}-\x{9fa5}]{1,2}$/u', $surname) || !preg_match('/^[\x{4e00}-\x{9fa5}]{1,2}$/u', $given)) {
                $err = '请填写 1–2 个汉字的姓与名。';
            } else {
                $res = WordSmith::pinyinSign($surname, $given);
                $rows = $res['rows'];
                if ($res['missing']) {
                    $err = '字库与姓氏表里都没有「' . implode('、', $res['missing'])
                        . '」的拼音数据，无法转换。站内拼音只覆盖 298 个起名用字与 127 个姓氏，'
                        . '其余汉字需要补一份完整拼音表才能支持——这是明确的覆盖边界，不做猜测。';
                }
            }
        }
        $h1 = '拼音署名与英文名书写规范';
        $faq = $this->faqFor('pinyin', $h1, 0);
        view('brand/english', [
            'title'      => '拼音署名与英文名书写规范_护照签证英文名怎么写 · ' . app('name'),
            'desc'       => '汉语拼音署名规则：姓在前名连写、名在前姓在后、名内空格、全大写四种写法的适用场景，附即时转换。',
            'keywords'   => '英文名怎么写,拼音署名,护照英文名,签证英文名,姓名拼音格式',
            'h1'         => $h1,
            'lead'       => '这个页面只做拼音署名，不做英文名推荐——英文名请走英文名大全。'
                . '护照、机票、签证、论文署名用的都是拼音这一套，填姓与名即可得到四种常见写法。',
            'surname'    => $surname,
            'given'      => $given,
            'rows'       => $rows,
            'err'        => $err,
            'faq'        => $faq,
            'jsonld'     => TaxonomyController::schemaFor($h1, '汉语拼音署名的四种常见写法与适用场景。', $faq),
            'related'    => $this->siblingLinks('yingwenming'),
            'breadcrumb' => ['首页' => '/', '英文名大全' => '/yingwenming/', '拼音署名' => ''],
        ]);
    }

    // ---------------------------------------------------------------- 商标

    /** /shangbiao/ 与 /shangbiao/{类别}/ */
    public function trademark(array $p): void
    {
        $cls = (int) ($p['cls'] ?? 0);
        if ($cls === 0) {
            $items = [];
            foreach (WordSmith::NICE as $n => [$label, $scope]) {
                $items[] = ['label' => '第 ' . $n . ' 类 ' . $label, 'url' => '/shangbiao/' . $n . '/', 'meta' => ''];
            }
            $faq = $this->faqFor('shangbiao', '商标起名', 0);
            view('taxonomy/hub', [
                'title'      => '商标起名_尼斯分类 45 个类别与商标名规则 · ' . app('name'),
                'desc'       => '商标注册要先选定尼斯分类的类别，共 45 类（1–34 类商品、35–45 类服务）。本站按类别给出适用范围与商标名候选。',
                'keywords'   => '商标起名,商标名称,尼斯分类,商标注册类别,45类商标',
                'h1'         => '商标起名',
                'lead'       => '注册商标要先选定类别——同一个名字在 45 个类别里是 45 件独立的申请，选错类别等于白注。'
                    . '下面按尼斯分类逐个列出适用范围，并给出该类别可用的字号候选。',
                'groups'     => [['title' => '按尼斯分类（1–34 商品，35–45 服务）', 'items' => $items]],
                'faq'        => $faq,
                'jsonld'     => TaxonomyController::schemaFor('商标起名', '尼斯分类 45 个类别与商标名候选。', $faq),
                'breadcrumb' => ['首页' => '/', '商标起名' => ''],
            ]);
            return;
        }
        if (!isset(WordSmith::NICE[$cls])) {
            $this->notFound();
            return;
        }
        [$label, $scope] = WordSmith::NICE[$cls];
        $h1 = '第 ' . $cls . ' 类商标起名：' . $label;
        $lead = '第 ' . $cls . ' 类涵盖' . $scope . '。商标名的核心约束是显著性——'
            . '不能是商品通用名称，也不能直接描述商品的功能、原料或特点。'
            . '下面给出的字号都取自与商品本身无关的语义域，具备显著性基础。';

        $facets = [];
        foreach (WordSmith::NICE as $n => [$l2, $s2]) {
            $facets[] = ['label' => '第 ' . $n . ' 类', 'url' => '/shangbiao/' . $n . '/', 'active' => $n === $cls];
        }
        $this->render('shangbiao', $h1, $lead, WordSmith::shangbiaoPool($cls), [
            'title'      => $h1 . '_商标名推荐与显著性说明 · ' . app('name'),
            'desc'       => $h1 . '：适用范围为' . $scope . '。按显著性规则给出字号候选，并说明注册前需做的近似检索。',
            'keywords'   => '第' . $cls . '类商标,' . $label . '商标起名,尼斯分类第' . $cls . '类',
            'base_url'   => '/shangbiao/' . $cls . '/',
            'facet_title' => '按尼斯分类',
            'facets'     => $facets,
            'facet_base' => '/shangbiao/',
            'breadcrumb' => ['首页' => '/', '商标起名' => '/shangbiao/', '第 ' . $cls . ' 类' => ''],
        ]);
    }

    // ---------------------------------------------------------------- 渲染

    // ------------------------------------------------------------ 查询

    /** 各条线的查询条件定义：分面标签、字数选项（空数组表示不提供字数筛选） */
    private static function queryConf(string $line): array
    {
        return [
            'xiaoming'    => ['分面' => '性别',     'lens' => [2, 3]],
            'wangming'    => ['分面' => '风格',     'lens' => [2, 3, 4]],
            'youximing'   => ['分面' => '职业方向', 'lens' => [2, 3]],
            'chongwuming' => ['分面' => '命名方式', 'lens' => [2, 3]],
            'yingwenming' => ['分面' => '首字母 / 性别', 'lens' => [3, 4, 5, 6, 7]],
            'gongsi'      => ['分面' => '行业',     'lens' => []],
            'dianpu'      => ['分面' => '行业',     'lens' => []],
            'pinpai'      => ['分面' => '行业',     'lens' => []],
            'shangbiao'   => ['分面' => '尼斯类别', 'lens' => []],
        ][$line] ?? ['分面' => '分类', 'lens' => []];
    }

    /** 该线的全部分面值 */
    private static function facetsOf(string $line, array $all): array
    {
        if ($line === 'yingwenming') {
            return array_merge(range('A', 'Z'), ['male', 'female']);
        }
        if ($line === 'shangbiao') {
            return array_map('strval', array_keys(WordSmith::NICE));
        }
        return array_map('strval', $all[$line]['facets'] ?? []);
    }

    /** 查询用的候选集：指定分面则只取该分面，否则取全部分面的并集并去重 */
    private function poolFor(string $line, string $facet, array $all): array
    {
        $rows = [];
        if ($line === 'yingwenming') {
            $sex = in_array($facet, ['male', 'female'], true) ? $facet : '';
            $ini = (strlen($facet) === 1 && ctype_alpha($facet)) ? strtoupper($facet) : '';
            $rows = WordSmith::englishPool($sex, $ini);
        } elseif ($line === 'shangbiao') {
            $keys = ($facet !== '' && isset(WordSmith::NICE[$facet])) ? [$facet] : array_map('strval', array_keys(WordSmith::NICE));
            foreach ($keys as $k) {
                $rows = array_merge($rows, WordSmith::shangbiaoPool($k));
            }
        } else {
            $m = $all[$line];
            $keys = ($facet !== '' && in_array($facet, $m['facets'], true)) ? [$facet] : $m['facets'];
            foreach ($keys as $f) {
                $rows = array_merge($rows, WordSmith::{$m['pool']}((string) $f));
            }
        }
        $seen = [];
        $out = [];
        foreach ($rows as $r) {
            if (isset($seen[$r['name']])) {
                continue;
            }
            $seen[$r['name']] = true;
            $out[] = $r;
        }
        return $out;
    }

    /**
     * 查询页：输入关键字与条件，服务端渲染匹配结果。
     *
     * 与宝宝起名一致的是「填条件 → 出结果」这条主路径；不同的是这里不走下单流程，
     * 直接给候选列表——泛名字和商业起名是浏览型需求，不需要排盘。
     * 用 GET 而非 POST，是为了让结果页可分享、可回退、可被浏览器记住。
     */
    public function search(array $p): void
    {
        $line = (string) ($p['line'] ?? '');
        $all  = self::meta();
        if (!isset($all[$line]) && !in_array($line, ['yingwenming', 'shangbiao'], true)) {
            http_response_code(404);
            view('errors/404', ['title' => '页面不存在']);
            return;
        }

        $conf   = self::queryConf($line);
        $facets = self::facetsOf($line, $all);
        $kw     = mb_substr(trim((string) get_param('kw')), 0, 20);
        $facet  = trim((string) get_param('facet'));
        $len    = (int) get_param('len');
        if ($facet !== '' && !in_array($facet, $facets, true)) {
            $facet = '';
        }
        if ($len > 0 && !in_array($len, $conf['lens'], true)) {
            $len = 0;
        }

        $rows     = $this->poolFor($line, $facet, $all);
        $total    = count($rows);
        $hit      = [];
        $capped   = false;
        $searched = ($kw !== '' || $facet !== '' || $len > 0);

        if ($searched) {
            foreach ($rows as $r) {
                if ($len > 0) {
                    $n = $line === 'yingwenming' ? strlen($r['name']) : mb_strlen($r['name']);
                    if ($n !== $len) {
                        continue;
                    }
                }
                if ($kw !== '') {
                    $hay = $r['name'] . ' ' . ($r['pinyin'] ?? '');
                    if (mb_stripos($hay, $kw) === false) {
                        continue;
                    }
                }
                $hit[] = $r;
                if (count($hit) >= 200) {
                    $capped = true;
                    break;
                }
            }
        }

        $lineName = $line === 'yingwenming' ? '英文名' : ($line === 'shangbiao' ? '商标起名' : $all[$line]['name']);
        $h1 = $searched ? $lineName . '查询结果' : $lineName . '查询';
        $lead = $searched
            ? '在 ' . $total . ' 条候选中共匹配到 ' . count($hit) . ' 条'
                . ($capped ? '（仅展示前 200 条，请再加条件缩小范围）' : '') . '。'
            : '在 ' . $total . ' 条候选中按条件查询，' . $conf['分面'] . '可留空表示不限。';

        $faq = [];
        if (!$searched) {
            $faq[] = ['q' => '查询和按分类浏览有什么区别？',
                'a' => '浏览是按分类一层层往下看；查询是反过来——你心里已经有一个字、一个音或一个范围，直接筛出来。'
                    . '比如公司起名想知道哪些字号里带「信」，用查询比翻分类快得多。'];
            $faq[] = ['q' => '关键字匹配名字里的哪个部分？',
                'a' => '匹配候选的名称与拼音两部分：输入汉字按字形匹配，输入拼音（如 xin）按读音匹配，两种都能命中。'];
        }

        view('brand/search', [
            'title'    => $h1 . '_' . $lineName . '条件查询 · ' . app('name'),
            'desc'     => '按关键字、' . $conf['分面'] . '与字数查询' . $lineName . '候选，候选池共 ' . $total . ' 条。',
            'keywords' => $lineName . '查询,' . $lineName . '搜索,' . $lineName . '筛选',
            'robots'   => 'noindex,follow',
            'h1'       => $h1,
            'lead'     => $lead,
            'line'     => $line,
            'lineName' => $lineName,
            'conf'     => $conf,
            'facets'   => $facets,
            'kw'       => $kw,
            'facet'    => $facet,
            'len'      => $len,
            'rows'     => $hit,
            'total'    => $total,
            'searched' => $searched,
            'faq'      => $faq,
            'breadcrumb' => ['首页' => '/', $lineName => '/' . $line . '/', '查询' => ''],
        ]);
    }

    private function render(string $line, string $h1, string $lead, array $rows, array $opt): void
    {
        $preview = !empty($opt['preview']);
        $per = $preview ? 30 : self::PER;
        $page = $preview ? 1 : page_no();
        $total = $opt['display_total'] ?? count($rows);
        $slice = $preview ? $rows : array_slice($rows, ($page - 1) * $per, $per);
        $faq = $opt['faq'] ?? $this->faqFor($line, $h1, $total);

        view('brand/list', [
            'title'      => $opt['title'],
            'desc'       => $opt['desc'],
            'keywords'   => $opt['keywords'],
            'h1'         => $h1,
            'lead'       => $lead,
            'rows'       => $slice,
            'total'      => $total,
            'page'       => $page,
            'per'        => $per,
            'display_total' => $displayTotal ?? null,
            'no_pager'   => $preview,
            'base_url'   => $opt['base_url'],
            'facet_title' => $opt['facet_title'] ?? '',
            'facets'     => $opt['facets'] ?? [],
            'faq'        => $faq,
            'jsonld'     => $opt['jsonld'] ?? TaxonomyController::schemaFor($h1, $opt['desc'], $faq),
            'related'    => $opt['related'] ?? $this->siblingLinks($line),
            'sources'    => $opt['sources'] ?? [],
            'search_url' => '/' . $line . '/search/',
            'breadcrumb' => $opt['breadcrumb'],
        ]);
    }

    /** 同组其它栏目内链 */
    private function siblingLinks(string $line): array
    {
        $groups = [
            'fanming'    => [['小名乳名', '/xiaoming/'], ['网名', '/wangming/'], ['游戏名', '/youximing/'],
                             ['宠物名', '/chongwuming/'], ['英文名', '/yingwenming/'], ['拼音署名', '/yingwenming/pinyin/']],
            'shangye'    => [['公司起名', '/gongsi/'], ['店铺起名', '/dianpu/'], ['品牌起名', '/pinpai/'], ['商标起名', '/shangbiao/']],
        ];
        $group = in_array($line, ['gongsi', 'dianpu', 'pinpai', 'shangbiao'], true) ? 'shangye' : 'fanming';
        $out = [];
        foreach ($groups[$group] as [$label, $url]) {
            $out[] = ['label' => $label, 'url' => $url];
        }
        $out[] = ['label' => '标签聚合', 'url' => '/tag/'];
        return $out;
    }

    private function faqFor(string $line, string $h1, int $total): array
    {
        $faq = [['q' => $h1 . '里的名字是怎么来的？',
                 'a' => '泛名字与商业起名的候选由站内造词规则从收录的 298 个汉字组合而成，不引入外部语料；'
                     . '英文名例外，用的是公开英文名列表（PDDL 1.0 / CC0 1.0）。本页当前列出 ' . $total . ' 条。']];
        if ($line === 'xiaoming') {
            $faq[] = ['q' => '小名可以随便取吗？',
                'a' => '小名不上户口，法律上没有限制，但学校、体检、社保等场合偶尔会用到，建议避开生僻字与不雅谐音。'];
            $faq[] = ['q' => '叠字小名会不会太常见？',
                'a' => '叠字本身很常见，重名率主要取决于取字。想降低重名率，可以把叠字换成「小X」或「阿X」结构。'];
        } elseif ($line === 'wangming') {
            $faq[] = ['q' => '网名要考虑五行和笔画吗？',
                'a' => '不需要。五行、五格那套口径只对姓名有约定，网名不承担这个功能，好听、好记、有辨识度就够了。'];
            $faq[] = ['q' => '网名用什么字最不容易撞？',
                'a' => '意象具体、组合非常见的字更不容易撞。单用「静」「梦」这类高频字撞名概率很高。'];
        } elseif ($line === 'youximing') {
            $faq[] = ['q' => '游戏名用生僻字会不会更好？',
                'a' => '不建议。生僻字在游戏内聊天、公会列表里可能显示为方框，队友也叫不出来，反而降低辨识度。'];
        } elseif ($line === 'chongwuming') {
            $faq[] = ['q' => '宠物名有哪些常见取法？',
                'a' => '最常用的是叠字（豆豆、球球）和食物名（汤圆、布丁）两种——前者宠物最容易记住、最容易形成条件反射，'
                    . '后者简单好记但重复率高。另外还有按毛色外形取名（小白、雪球）、偏硬朗的叫法（闪电、阿虎），'
                    . '以及直接用英文名（Lucky、Coco）。'];
            $faq[] = ['q' => '宠物名几个字最合适？',
                'a' => '两字最常见。宠物的听觉辨识以音节数为先，两音节（叠字或双字）最好叫、最容易训练；'
                    . '三字以上日常叫起来会不自觉省略，反而不利于建立条件反射。'];
            $faq[] = ['q' => '这些宠物名是怎么来的？',
                'a' => '来自公开宠物名列表中反复出现的常见叫法，站内做了归并与分类，没有杜撰名字；'
                    . '另有「字库型」一组由站内 298 字字库按规则生成。数据来源已列在页面上。'];
            $faq[] = ['q' => '宠物名要考虑五行笔画吗？',
                'a' => '不需要。五行、五格那套口径只对姓名有约定，宠物名不承担这个功能。'];
        } elseif ($line === 'english') {
            $faq[] = ['q' => '为什么没有英文名的含义和词源？',
                'a' => '本站使用的公开英文名列表只含拼写与性别归属，不含语源与释义。'
                    . '没有可靠来源的释义我们不写——编一个「源自拉丁语，意为光明」很容易，但那是不负责任的。要查词源请另行参考专门的英文名资料。'];
            $faq[] = ['q' => '怎么根据中文名挑英文名？',
                'a' => '三条常用思路：一是首字母与中文名拼音呼应（姓李可选 L 开头）；'
                    . '二是音节数与中文名接近，读起来有呼应；三是避开有明显歧义或已被广泛使用的名字。'];
            $faq[] = ['q' => '英文名需要和护照上的拼音一致吗？',
                'a' => '不需要，两者用途不同。护照、机票、签证必须用拼音且与证件完全一致；'
                    . '英文名用于日常称呼、名片、邮箱署名等场合，是自选的。'];
        } elseif ($line === 'pinyin') {
            $faq[] = ['q' => '为什么这里不直接给英文名？',
                'a' => '英文名推荐在英文名大全栏目，用的是公开英文名列表。这个页面只负责拼音署名——'
                    . '护照、机票、签证、论文署名用的都是拼音，不是自选的英文名，两者不能混。'];
            $faq[] = ['q' => '护照和签证上的英文名该怎么写？',
                'a' => '中国大陆护照按汉语拼音标注，姓在前、名连写、首字母大写，如「李梓涵」写作 Li Zihan。'
                    . '机票与签证务必与证件完全一致，包括空格位置，所以页面里也给了全大写形式。'];
            $faq[] = ['q' => '拼音里为什么没有声调符号？',
                'a' => '护照、机票、签证系统的字段只接受拉丁字母，加声调符号会导致校验失败，'
                    . '所以署名场景统一用无声调形式。ü 按护照规范写作 yu，如「吕」写作 Lyu。'];
        } elseif ($line === 'shangbiao') {
            $faq[] = ['q' => '商标为什么必须先选类别？',
                'a' => '商标保护是按类别划分的。同一个名字在第 25 类（服装）注册成功，不代表在第 43 类（餐饮）也受保护——'
                    . '那是两件独立的申请。选错类别，等于在真正用到的领域没有保护。'];
            $faq[] = ['q' => '什么样的商标名缺乏显著性？',
                'a' => '三类最容易被驳回：一是商品通用名称（如「纯棉」用在服装上）；'
                    . '二是直接描述功能、原料、特点的词（如「速干」用在运动服上）；三是过于简单或常见的图形、字母。'
                    . '本站给出的字号都取自与商品无关的语义域，正是为了避开这三点。'];
            $faq[] = ['q' => '这里给出的名字能注册吗？',
                'a' => '不能作为注册可行性判断。能否注册取决于近似检索结果、类别选择与审查员裁量，'
                    . '本站不提供检索能力，也不构成法律意见。定名前请通过官方渠道或代理机构做近似检索。'];
        } else {
            $faq[] = ['q' => '公司名和店铺名的取名规则一样吗？',
                'a' => '不一样。公司名受《企业名称登记管理规定》约束，要含行业词与组织形式；'
                    . '店铺招牌名相对自由，更看重招牌上的辨识度。所以两个栏目用的是不同结构。'];
            $faq[] = ['q' => '字号要不要考虑五行？',
                'a' => '民俗上会考虑，但企业名称的法定要求只涉及是否重名、是否含禁用词。'
                    . '本站只做字号层面的意象搭配，不做吉凶判断。'];
        }
        $faq[] = ['q' => '这些名字可以直接用吗？',
            'a' => '可以作为候选参考。所有候选都是规则生成的，属民俗文化参考，不构成命理结论、'
                . '商标注册可行性判断或任何法律意见。'];
        return $faq;
    }

    private function notFound(): void
    {
        http_response_code(404);
        view('errors/404', ['title' => '栏目不存在']);
    }
}
