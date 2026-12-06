<?php
/**
 * 泛名字（小名 / 网名 / 游戏名 / 宠物名 / 英文名 / 拼音署名）与
 * 商业起名（公司 / 店铺 / 品牌 / 商标）的造词引擎。
 *
 * 数据来源分两类，页面与文档中均已分别标注：
 *   1) 站内 qm_char 字库（298 字，带拼音、五行、语义域、气质、笔画）
 *   2) 本文件的规则表（修饰字、后缀词、行业枚举、尼斯分类）
 * 另有 data/english_names.json 一份英文名列表，授权为 PDDL 1.0 / CC0 1.0（公有领域奉献），
 * 只含拼写与性别归属，不含语源与含义——页面已如实标注该边界。
 *
 * 生成全部确定性：同一入参永远得到同一结果，页面内容稳定可收录。
 */
final class WordSmith
{
    /** 网名风格 → 修饰字。各风格互不重叠，避免分面页之间内容重复。 */
    public const MOD_STYLE = [
        '古风' => ['听', '望', '寻', '问', '枕', '拾', '染', '揽', '拂', '渡', '归', '知', '遇', '见', '慕', '念'],
        '清新' => ['小', '若', '如', '与', '共', '且', '亦', '自'],
        '简约' => ['一', '半', '无'],
        '飒爽' => ['携', '策', '纵', '踏', '啸', '饮', '斩', '擎'],
    ];

    /** 游戏名职业 → 取字语义域 + 后缀 */
    public const GAME_ROLE = [
        '剑客' => ['域' => ['金器', '山石'], '后缀' => ['无双', '问剑', '长歌']],
        '术士' => ['域' => ['天象', '才学'], '后缀' => ['星术', '天机', '玄策']],
        '游侠' => ['域' => ['舟车', '水文'], '后缀' => ['行者', '江湖', '不悔']],
        '将军' => ['域' => ['德行', '宫室'], '后缀' => ['天下', '战魂', '长安']],
    ];

    /** 宠物名命名方式（来自 data/pet_names.json 的公开词表，另加一个字库生成型） */
    public const PET_TYPE = ['叠字型', '食物型', '可爱型', '外形型', '帅气型', '英文型', '字库型'];

    /** 小名性别分面 */
    public const XM_SEX = ['男宝', '女宝'];

    /** 店铺业态后缀（规则表） */
    public const SHOP_SUFFIX = ['馆', '坊', '轩', '堂', '斋', '铺', '行', '舍', '居', '阁', '屋', '社'];

    /** 组织形式（规则表） */
    public const ORG_SUFFIX = ['有限公司', '有限责任公司', '工作室', '商贸行', '中心', '事务所'];

    /**
     * 行业枚举（规则表）：每个行业给出适用的语义域，字号从这些域的字库里取。
     */
    public const HANGYE = [
        '餐饮美食' => ['域' => ['草木', '时令', '水文'], '说明' => '餐饮字号宜取时令、鲜洁、水润之象，忌用生僻字以免顾客记不住。'],
        '服饰鞋包' => ['域' => ['织物', '姿容', '玉石'], '说明' => '服饰字号宜取织物、仪容、光华之象，读感要柔和上口。'],
        '科技数码' => ['域' => ['才学', '金器', '天象'], '说明' => '科技字号宜取智识、金属、光曜之象，字形宜简、笔画宜少，便于做标识。'],
        '教育培训' => ['域' => ['才学', '德行', '宫室'], '说明' => '教育字号宜取学问、德行、堂奥之象，忌用轻浮字。'],
        '医疗健康' => ['域' => ['德行', '草木', '宫室'], '说明' => '医疗字号宜取仁德、草木、安适之象，忌用锐利、金戈字。'],
        '美妆美业' => ['域' => ['姿容', '玉石', '草木'], '说明' => '美业字号宜取仪容、珠玉、草木之象，偏柔美气质更贴合客群。'],
        '家居建材' => ['域' => ['宫室', '山石', '草木'], '说明' => '家居字号宜取安宅、磐石、林木之象，求稳。'],
        '商贸零售' => ['域' => ['金器', '器物', '舟车'], '说明' => '商贸字号宜取财货、器用、流通之象，读来干脆。'],
        '文化传媒' => ['域' => ['才学', '德行', '天象'], '说明' => '文化字号宜取文采、德望、云霞之象，可略雅。'],
        '物流运输' => ['域' => ['舟车', '水文', '金器'], '说明' => '物流字号宜取舟行、川流、迅捷之象，忌用滞留义的字。'],
        '金融投资' => ['域' => ['金器', '玉石', '天象'], '说明' => '金融字号宜取金玉、昌明之象，字形要端正可信。'],
        '农业食品' => ['域' => ['草木', '山石', '时令'], '说明' => '农食字号宜取禾木、田土、节令之象，求天然感。'],
        '建筑工程' => ['域' => ['山石', '宫室', '草木'], '说明' => '建筑字号宜取山岳、营造、林木之象，字形宜厚重。'],
        '旅游酒店' => ['域' => ['宫室', '水文', '山石'], '说明' => '旅宿字号宜取安舍、山水之象，画面感要强。'],
        '母婴亲子' => ['域' => ['人伦', '姿容', '草木'], '说明' => '母婴字号宜取亲昵、柔美、生机之象，叠字与柔音最讨喜。'],
        '宠物服务' => ['域' => ['草木', '人伦', '器物'], '说明' => '宠物业字号宜取亲昵、草木生机之象，可活泼一些。'],
    ];

    /**
     * 尼斯分类第 11 版（1–34 类为商品，35–45 类为服务）。
     * 这是商标注册必须选定的类别表，属公开条约分类，此处只收录类别号与适用范围摘要，
     * 完整的商品/服务项清单需以官方《类似商品和服务区分表》为准。
     */
    public const NICE = [
        1 => ['化学原料', '工业、科学用化学品，肥料，未加工塑料'],
        2 => ['颜料油漆', '颜料、清漆、防锈剂、着色剂'],
        3 => ['日化用品', '洗衣用漂白剂、清洁制剂、化妆品、牙膏'],
        4 => ['燃料油脂', '工业用油、润滑油、燃料、照明用蜡烛'],
        5 => ['医药', '药品、医用营养品、消毒剂、卫生用品'],
        6 => ['金属材料', '普通金属及其合金、金属建筑材料、五金件'],
        7 => ['机械设备', '机器、机床、马达、机器传动件'],
        8 => ['手工器械', '手工具、餐具、剃刀、随身武器'],
        9 => ['科学仪器', '计算机、软件、电子设备、测量仪器'],
        10 => ['医疗器械', '外科、医疗、牙科和兽医用仪器与器械'],
        11 => ['灯具空调', '照明、加热、制冷、通风、供水设备'],
        12 => ['运输工具', '车辆、船舶、飞机及其零部件'],
        13 => ['军火烟火', '火器、弹药、烟火、爆炸物'],
        14 => ['珠宝钟表', '贵金属及其合金、珠宝、钟表'],
        15 => ['乐器', '乐器及其配件'],
        16 => ['办公用品', '纸、印刷品、文具、教学用品'],
        17 => ['橡胶制品', '未加工和半加工橡胶、塑料、绝缘材料'],
        18 => ['皮革皮具', '皮革、箱包、伞、手杖'],
        19 => ['建筑材料', '非金属建筑材料、沥青、可移动建筑物'],
        20 => ['家具', '家具、镜子、相框、木制品'],
        21 => ['厨房洁具', '家用或厨房用具、梳子、清洁用具'],
        22 => ['绳网袋篷', '绳、网、帐篷、帆、纺织用纤维'],
        23 => ['纱线丝', '纺织用纱和线'],
        24 => ['布料床单', '织物、床上用品、毛巾、窗帘'],
        25 => ['服装鞋帽', '服装、鞋、帽、袜、领带'],
        26 => ['纽扣拉链', '花边、刺绣、纽扣、拉链、饰针'],
        27 => ['地毯席垫', '地毯、地垫、墙纸、非纺织品挂毯'],
        28 => ['健身器材', '游戏、玩具、体育用品、圣诞树装饰'],
        29 => ['食品', '肉、鱼、家禽、腌制干制的水果蔬菜'],
        30 => ['方便食品', '咖啡、茶、米、面粉、调味品、糕点'],
        31 => ['饲料种籽', '谷物、新鲜水果蔬菜、种子、活动物'],
        32 => ['啤酒饮料', '啤酒、矿泉水、果汁、无酒精饮料'],
        33 => ['酒', '含酒精饮料（啤酒除外）'],
        34 => ['烟草烟具', '烟草、烟具、火柴'],
        35 => ['广告销售', '广告、商业经营、企业管理、零售与批发服务'],
        36 => ['金融物管', '保险、金融事务、货币事务、不动产管理'],
        37 => ['建筑修理', '建筑施工、修理、安装服务'],
        38 => ['通讯服务', '电信、通讯服务'],
        39 => ['运输贮藏', '运输、货物贮存、旅行安排'],
        40 => ['材料加工', '材料处理与加工服务'],
        41 => ['教育娱乐', '教育、培训、娱乐、文体活动'],
        42 => ['网站服务', '科学技术服务、计算机软硬件设计与开发'],
        43 => ['餐饮住宿', '餐饮、住宿服务'],
        44 => ['医疗园艺', '医疗、卫生、美容、园艺服务'],
        45 => ['社会服务', '法律服务、安全保卫、婚介、殡葬服务'],
    ];

    /** 声调符号 → 无调字母 */
    private const TONE_MAP = [
        'ā' => 'a', 'á' => 'a', 'ǎ' => 'a', 'à' => 'a',
        'ē' => 'e', 'é' => 'e', 'ě' => 'e', 'è' => 'e',
        'ī' => 'i', 'í' => 'i', 'ǐ' => 'i', 'ì' => 'i',
        'ō' => 'o', 'ó' => 'o', 'ǒ' => 'o', 'ò' => 'o',
        'ū' => 'u', 'ú' => 'u', 'ǔ' => 'u', 'ù' => 'u',
        'ǖ' => 'ü', 'ǘ' => 'ü', 'ǚ' => 'ü', 'ǜ' => 'ü', 'ü' => 'ü',
        'ń' => 'n', 'ň' => 'n', 'ǹ' => 'n', 'ḿ' => 'm',
    ];

    private static ?array $chars = null;
    private static ?array $en = null;

    private static function chars(): array
    {
        return self::$chars ??= NameGenerator::loadChars();
    }

    /** 按条件取字，按笔画与字序稳定排序 */
    private static function pick(callable $filter, int $limit = 9999): array
    {
        $out = [];
        foreach (self::chars() as $c) {
            if ($filter($c)) {
                $out[] = $c;
            }
        }
        usort($out, static fn($a, $b) => [$a['kangxi_strokes'], $a['char']] <=> [$b['kangxi_strokes'], $b['char']]);
        return array_slice($out, 0, $limit);
    }

    private static function row(string $name, string $pinyin, string $note): array
    {
        return ['name' => $name, 'pinyin' => $pinyin, 'note' => $note];
    }

    /** 按名称去重（同名保留首次出现） */
    private static function dedupe(array $rows): array
    {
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

    // ------------------------------------------------------------ 小名乳名

    /** 小名候选池。$sex 取 XM_SEX 之一，空串表示不筛。 */
    public static function xiaomingPool(string $sex = ''): array
    {
        $pool = self::pick(static function ($c) use ($sex) {
            $g = $c['gender'] ?? 'u';
            if ($sex === '男宝') {
                if ($g === 'f') {
                    return false;
                }
            } elseif ($sex === '女宝') {
                if ($g === 'm') {
                    return false;
                }
            }
            return (int) $c['kangxi_strokes'] <= 10;
        }, 46);

        $rows = [];
        foreach ($pool as $c) {
            $rows[] = self::row($c['char'] . $c['char'], $c['pinyin'] . ' ' . $c['pinyin'],
                '叠字小名，取自「' . $c['char'] . '」（' . $c['wuxing'] . '属性、' . $c['kangxi_strokes'] . '画），读音轻软好叫。');
        }
        foreach ($pool as $c) {
            $rows[] = self::row('小' . $c['char'], 'xiǎo ' . $c['pinyin'],
                '「小」字前缀是乳名里最通用的构词方式，亲切且不易重名。');
        }
        foreach (array_slice($pool, 0, 24) as $c) {
            $rows[] = self::row('阿' . $c['char'], 'ā ' . $c['pinyin'],
                '「阿」字前缀偏南方口语习惯，音节开口，长辈叫起来顺口。');
        }
        foreach (array_slice($pool, 0, 30) as $c) {
            $rows[] = self::row($c['char'] . '儿', $c['pinyin'] . ' ér',
                '加「儿」尾音是北方口语习惯，音节拖长，叫起来更亲昵。');
        }
        return self::dedupe($rows);
    }

    // ------------------------------------------------------------ 网名

    /** 网名候选池。$style 取 MOD_STYLE 的键，空串表示不筛。 */
    public static function wangmingPool(string $style = ''): array
    {
        $poetic = self::pick(static fn($c) => in_array($c['semantic'] ?? '', ['天象', '水文', '草木', '时令', '山石'], true), 30);
        $styles = $style !== '' && isset(self::MOD_STYLE[$style]) ? [$style => self::MOD_STYLE[$style]] : self::MOD_STYLE;

        $rows = [];
        foreach ($styles as $st => $mods) {
            foreach ($mods as $m) {
                foreach ($poetic as $c) {
                    $rows[] = self::row($m . $c['char'], $m . ' ' . $c['pinyin'],
                        $st . '风格：「' . $m . '」加「' . $c['char'] . '」（' . $c['semantic'] . '意象），一动一静。');
                }
            }
        }
        if ($style === '') {
            $n = count($poetic);
            for ($i = 0; $i < $n; $i++) {
                for ($j = 0; $j < $n; $j++) {
                    if ($i === $j || $poetic[$i]['semantic'] === $poetic[$j]['semantic'] && $i > $j) {
                        continue;
                    }
                    $a = $poetic[$i];
                    $b = $poetic[$j];
                    $rows[] = self::row($a['char'] . $b['char'], $a['pinyin'] . ' ' . $b['pinyin'],
                        '双意象字：' . $a['semantic'] . '配' . $b['semantic'] . '，画面统一，适合做 ID。');
                }
            }
        }
        return self::dedupe($rows);
    }

    // ------------------------------------------------------------ 游戏名

    /** 游戏名候选池。$role 取 GAME_ROLE 的键。 */
    public static function youximingPool(string $role = ''): array
    {
        $roles = $role !== '' && isset(self::GAME_ROLE[$role]) ? [$role => self::GAME_ROLE[$role]] : self::GAME_ROLE;
        $rows = [];
        foreach ($roles as $rn => $cfg) {
            $pool = self::pick(static fn($c) => in_array($c['semantic'] ?? '', $cfg['域'], true)
                && ($c['tone'] ?? '中') !== '柔', 22);
            $n = count($pool);
            for ($i = 0; $i < $n; $i++) {
                for ($j = 0; $j < $n; $j++) {
                    if ($i === $j) {
                        continue;
                    }
                    $a = $pool[$i];
                    $b = $pool[$j];
                    $rows[] = self::row($a['char'] . $b['char'], $a['pinyin'] . ' ' . $b['pinyin'],
                        $rn . '向：' . $a['semantic'] . '配' . $b['semantic'] . '，气质统一。');
                }
            }
            foreach ($pool as $a) {
                foreach ($cfg['后缀'] as $s) {
                    $rows[] = self::row($a['char'] . $s, $a['pinyin'] . ' ' . $s,
                        $rn . '向：「' . $a['char'] . '」加后缀「' . $s . '」补足气势。');
                }
            }
        }
        return self::dedupe($rows);
    }

    // ------------------------------------------------------------ 宠物名

    /** 宠物名公开词表（data/pet_names.json） */
    private static ?array $pet = null;

    public static function petData(): array
    {
        if (self::$pet === null) {
            $f = __DIR__ . '/../../data/pet_names.json';
            self::$pet = is_file($f) ? (json_decode((string) file_get_contents($f), true) ?: []) : [];
        }
        return self::$pet;
    }

    /**
     * 宠物名候选池。$type 取 PET_TYPE 之一。
     * 前六类来自公开宠物名词表，'字库型' 由站内字库按规则生成。
     */
    public static function chongwumingPool(string $type = ''): array
    {
        if ($type !== '' && $type !== '字库型') {
            $c = self::petData()['categories'][$type] ?? null;
            if ($c === null) {
                return [];
            }
            $rows = [];
            foreach ($c['names'] as $n) {
                $rows[] = self::row($n, '', $type . '：' . $c['note']);
            }
            return $rows;
        }
        return self::chongwuFromChars($type);
    }

    /** 字库型宠物名：用站内字库按叠字、小字、双字三种结构生成 */
    private static function chongwuFromChars(string $type = ''): array
    {
        $cute = self::pick(static fn($c) => (int) $c['kangxi_strokes'] <= 9
            && in_array($c['semantic'] ?? '', ['草木', '天象', '水文', '姿容', '玉石'], true), 26);
        $rows = [];
        if ($type === '' || $type === '叠字型') {
            foreach ($cute as $c) {
                $rows[] = self::row($c['char'] . $c['char'], $c['pinyin'] . ' ' . $c['pinyin'],
                    '叠字型：音节短、重复度高，是宠物名最通用的一类。');
            }
        }
        if ($type === '' || $type === '小字型') {
            foreach ($cute as $c) {
                $rows[] = self::row('小' . $c['char'], 'xiǎo ' . $c['pinyin'],
                    '小字型：加「小」字前缀，适合体型小或幼年宠物。');
            }
        }
        if ($type === '' || $type === '字库型') {
            $n = count($cute);
            for ($i = 0; $i < $n; $i++) {
                for ($j = 0; $j < $n; $j++) {
                    if ($i === $j) {
                        continue;
                    }
                    $a = $cute[$i];
                    $b = $cute[$j];
                    $rows[] = self::row($a['char'] . $b['char'], $a['pinyin'] . ' ' . $b['pinyin'],
                        '双字型：' . $a['semantic'] . '配' . $b['semantic'] . '，意象轻盈。');
                }
            }
        }
        return self::dedupe($rows);
    }

    // ------------------------------------------------------------ 英文名

    /** 英文名列表（data/english_names.json，PDDL 1.0 / CC0 1.0） */
    public static function english(): array
    {
        if (self::$en !== null) {
            return self::$en;
        }
        $f = __DIR__ . '/../../data/english_names.json';
        self::$en = is_file($f) ? (json_decode((string) file_get_contents($f), true) ?: []) : [];
        return self::$en;
    }

    /** 英文名候选。$sex 取 male/female/'' ，$initial 取 A-Z 或 '' */
    public static function englishPool(string $sex = '', string $initial = ''): array
    {
        $d = self::english();
        $male = $d['male'] ?? [];
        $female = $d['female'] ?? [];
        if ($sex === 'male') {
            $list = $male;
        } elseif ($sex === 'female') {
            $list = $female;
        } else {
            $list = array_values(array_unique(array_merge($male, $female)));
            sort($list);
        }
        $rows = [];
        foreach ($list as $n) {
            if ($initial !== '' && strtoupper($n[0]) !== $initial) {
                continue;
            }
            $isM = in_array($n, $male, true);
            $isF = in_array($n, $female, true);
            $sexNote = $isM && $isF ? '男女通用' : ($isM ? '多用于男名' : '多用于女名');
            $rows[] = self::row($n, '', $sexNote . '；首字母 ' . strtoupper($n[0]) . '，可用于英文署名与对外称呼。');
        }
        return $rows;
    }

    /** 英文名首字母分布 */
    public static function englishInitials(): array
    {
        $d = self::english();
        $out = [];
        foreach (range('A', 'Z') as $L) {
            $m = 0;
            $f = 0;
            foreach ($d['male'] ?? [] as $n) {
                if (strtoupper($n[0]) === $L) {
                    $m++;
                }
            }
            foreach ($d['female'] ?? [] as $n) {
                if (strtoupper($n[0]) === $L) {
                    $f++;
                }
            }
            $out[$L] = $m + $f;
        }
        return $out;
    }

    // ------------------------------------------------------------ 拼音署名

    /** 取单字拼音（无声调）。查找顺序：站内字库 → 姓氏表。取不到返回 null。 */
    public static function pinyinOf(string $ch): ?string
    {
        $all = self::chars();
        $py = $all[$ch]['pinyin'] ?? null;
        if ($py === null || $py === '') {
            $py = Db::value('SELECT pinyin FROM qm_surname WHERE surname = ? LIMIT 1', [$ch]);
        }
        if ($py === null || $py === '') {
            return null;
        }
        $py = strtr((string) $py, self::TONE_MAP);
        $py = str_replace(['lü', 'nü'], ['lyu', 'nyu'], $py);
        return str_replace('ü', 'u', $py);
    }

    /** 拼音署名四种写法。返回 ['rows'=>[], 'missing'=>[]] */
    public static function pinyinSign(string $surname, string $given): array
    {
        $missing = [];
        $conv = static function (string $str) use (&$missing): array {
            $out = [];
            foreach (preg_split('//u', $str, -1, PREG_SPLIT_NO_EMPTY) as $ch) {
                $py = self::pinyinOf($ch);
                if ($py === null) {
                    $missing[] = $ch;
                } else {
                    $out[] = $py;
                }
            }
            return $out;
        };
        $sur = $conv($surname);
        $giv = $conv($given);
        if ($missing) {
            return ['rows' => [], 'missing' => array_values(array_unique($missing))];
        }
        $surS = implode(' ', array_map('ucfirst', $sur));
        $givS = ucfirst(implode('', $giv));
        $givSp = implode(' ', array_map('ucfirst', $giv));
        return ['missing' => [], 'rows' => [
            self::row($surS . ' ' . $givS, '', '姓在前、名连写，中国大陆护照与正式文件的通用写法。'),
            self::row($givS . ' ' . $surS, '', '名在前、姓在后，贴近英语习惯，适合对外场合。'),
            self::row($givSp . ' ' . $surS, '', '名内部再空格，便于外国人逐字读出。'),
            self::row(strtoupper($surS . ' ' . $givS), '', '全大写，用于机票、签证等需要与证件完全一致。'),
        ]];
    }

    // ------------------------------------------------------------ 商业起名

    /**
     * 字号首词素：表「取什么意」。首字定基调，是字号的立意所在。
     * 与次词素搭配后读作「动宾」或「修饰+主体」，这才是真实字号成词的方式——
     * 此前用语义域内的单字随机配对，会得到「引心」「心月」这类不成词的组合。
     */
    public const ZIHAO_HEAD = [
        '信' => ['诚信', 'xìn'],
        '诚' => ['真诚', 'chéng'],
        '德' => ['德行', 'dé'],
        '仁' => ['仁厚', 'rén'],
        '义' => ['义理', 'yì'],
        '智' => ['智慧', 'zhì'],
        '谦' => ['谦和', 'qiān'],
        '忠' => ['忠正', 'zhōng'],
        '厚' => ['厚道', 'hòu'],
        '善' => ['善美', 'shàn'],
        '惠' => ['惠泽', 'huì'],
        '恩' => ['恩泽', 'ēn'],
        '泽' => ['泽润', 'zé'],
        '济' => ['济世', 'jì'],
        '益' => ['增益', 'yì'],
        '宏' => ['宏大', 'hóng'],
        '广' => ['广博', 'guǎng'],
        '博' => ['博远', 'bó'],
        '高' => ['高远', 'gāo'],
        '远' => ['悠远', 'yuǎn'],
        '中' => ['中正', 'zhōng'],
        '华' => ['华夏', 'huá'],
        '盛' => ['兴盛', 'shèng'],
        '隆' => ['隆昌', 'lóng'],
        '昌' => ['昌盛', 'chāng'],
        '荣' => ['繁荣', 'róng'],
        '泰' => ['安泰', 'tài'],
        '恒' => ['恒久', 'héng'],
        '永' => ['永续', 'yǒng'],
        '兴' => ['兴旺', 'xìng'],
        '金' => ['金玉', 'jīn'],
        '鑫' => ['兴盛', 'xīn'],
        '瑞' => ['祥瑞', 'ruì'],
        '祥' => ['吉祥', 'xiáng'],
        '吉' => ['吉庆', 'jí'],
        '福' => ['福泽', 'fú'],
        '富' => ['富足', 'fù'],
        '贵' => ['尊贵', 'guì'],
        '丰' => ['丰盈', 'fēng'],
        '裕' => ['宽裕', 'yù'],
        '利' => ['利济', 'lì'],
        '汇' => ['汇聚', 'huì'],
        '通' => ['通达', 'tōng'],
        '达' => ['畅达', 'dá'],
        '顺' => ['顺遂', 'shùn'],
        '和' => ['和合', 'hé'],
        '安' => ['安宁', 'ān'],
        '康' => ['康健', 'kāng'],
        '宁' => ['宁和', 'níng'],
        '庆' => ['吉庆', 'qìng'],
        '嘉' => ['嘉美', 'jiā'],
        '新' => ['维新', 'xīn'],
        '创' => ['开创', 'chuàng'],
        '卓' => ['卓越', 'zhuó'],
        '越' => ['超越', 'yuè'],
        '优' => ['优渥', 'yōu'],
        '佳' => ['佳美', 'jiā'],
        '先' => ['先进', 'xiān'],
        '锐' => ['锐意', 'ruì'],
        '精' => ['精工', 'jīng'],
        '光' => ['光华', 'guāng'],
        '辉' => ['辉煌', 'huī'],
        '耀' => ['光耀', 'yào'],
        '明' => ['明亮', 'míng'],
        '锦' => ['锦绣', 'jǐn'],
        '雅' => ['雅正', 'yǎ'],
        '清' => ['清正', 'qīng'],
        '正' => ['端正', 'zhèng'],
        '真' => ['真纯', 'zhēn'],
        '勤' => ['勤勉', 'qín'],
        '强' => ['刚强', 'qiáng'],
        '健' => ['健朗', 'jiàn'],
        '云' => ['云程', 'yún'],
        '星' => ['星辰', 'xīng'],
        '宇' => ['宇内', 'yǔ'],
        '海' => ['海纳', 'hǎi'],
        '山' => ['山岳', 'shān'],
        '林' => ['林茂', 'lín'],
        '元' => ['元始', 'yuán'],
        '志' => ['志远', 'zhì'],
        '文' => ['文华', 'wén'],
        '思' => ['思远', 'sī'],
        '拓' => ['开拓', 'tà'],
        '联' => ['联合', 'lián'],
        '合' => ['和合', 'hé'],
    ];

    /** 字号次词素：表「成什么业」。 */
    public const ZIHAO_TAIL = [
        '达' => ['通达', 'dá'],
        '通' => ['畅达', 'tōng'],
        '源' => ['源头', 'yuán'],
        '业' => ['基业', 'yè'],
        '科' => ['专精', 'kē'],
        '创' => ['开创', 'chuàng'],
        '腾' => ['腾达', 'téng'],
        '宇' => ['宇内', 'yǔ'],
        '丰' => ['丰盈', 'fēng'],
        '隆' => ['隆昌', 'lóng'],
        '昌' => ['昌盛', 'chāng'],
        '茂' => ['茂盛', 'mào'],
        '安' => ['安定', 'ān'],
        '康' => ['康宁', 'kāng'],
        '顺' => ['顺遂', 'shùn'],
        '捷' => ['敏捷', 'jié'],
        '兴' => ['振兴', 'xìng'],
        '盛' => ['兴盛', 'shèng'],
        '华' => ['华彩', 'huá'],
        '泰' => ['安泰', 'tài'],
        '瑞' => ['祥瑞', 'ruì'],
        '祥' => ['吉祥', 'xiáng'],
        '和' => ['和合', 'hé'],
        '信' => ['诚信', 'xìn'],
        '诚' => ['真诚', 'chéng'],
        '德' => ['德行', 'dé'],
        '智' => ['智慧', 'zhì'],
        '慧' => ['聪慧', 'huì'],
        '明' => ['明达', 'míng'],
        '光' => ['光华', 'guāng'],
        '辉' => ['辉煌', 'huī'],
        '耀' => ['光耀', 'yào'],
        '彩' => ['华彩', 'cǎi'],
        '锦' => ['锦绣', 'jǐn'],
        '新' => ['新意', 'xīn'],
        '奇' => ['奇巧', 'qí'],
        '越' => ['超越', 'yuè'],
        '超' => ['超群', 'chāo'],
        '群' => ['群英', 'qún'],
        '伟' => ['雄伟', 'wěi'],
        '壮' => ['壮盛', 'zhuàng'],
        '强' => ['刚强', 'qiáng'],
        '健' => ['健朗', 'jiàn'],
        '平' => ['平顺', 'píng'],
        '宁' => ['宁和', 'níng'],
        '静' => ['静定', 'jìng'],
        '雅' => ['雅正', 'yǎ'],
        '素' => ['素朴', 'sù'],
        '真' => ['真纯', 'zhēn'],
        '善' => ['善美', 'shàn'],
        '美' => ['美好', 'měi'],
        '良' => ['良善', 'liáng'],
        '恩' => ['恩泽', 'ēn'],
        '泽' => ['泽润', 'zé'],
        '润' => ['润泽', 'rùn'],
        '济' => ['济世', 'jì'],
        '益' => ['增益', 'yì'],
        '增' => ['增长', 'zēng'],
        '发' => ['发达', 'fā'],
        '旺' => ['旺盛', 'wàng'],
        '荣' => ['繁荣', 'róng'],
        '富' => ['富足', 'fù'],
        '贵' => ['尊贵', 'guì'],
        '福' => ['福泽', 'fú'],
        '吉' => ['吉庆', 'jí'],
        '庆' => ['吉庆', 'qìng'],
        '嘉' => ['嘉美', 'jiā'],
        '恒' => ['恒久', 'héng'],
        '永' => ['永续', 'yǒng'],
        '长' => ['长久', 'zhǎng'],
        '广' => ['广博', 'guǎng'],
        '博' => ['博远', 'bó'],
        '大' => ['宏大', 'dà'],
        '宏' => ['宏大', 'hóng'],
        '高' => ['高远', 'gāo'],
        '深' => ['深厚', 'shēn'],
        '清' => ['清正', 'qīng'],
        '正' => ['端正', 'zhèng'],
        '中' => ['中正', 'zhōng'],
        '成' => ['成事', 'chéng'],
        '功' => ['功业', 'gōng'],
        '实' => ['笃实', 'shí'],
        '质' => ['质地', 'zhì'],
        '品' => ['品质', 'pǐn'],
        '优' => ['优渥', 'yōu'],
        '精' => ['精工', 'jīng'],
        '细' => ['精细', 'xì'],
        '晟' => ['光明', 'chéng'],
        '昊' => ['广大', 'hào'],
        '辰' => ['星辰', 'chén'],
        '阳' => ['阳和', 'yáng'],
        '川' => ['川流', 'chuān'],
        '洋' => ['浩瀚', 'yáng'],
        '峰' => ['高峰', 'fēng'],
        '岳' => ['山岳', 'yuè'],
        '松' => ['松柏', 'sōng'],
        '柏' => ['松柏', 'bǎi'],
        '楠' => ['楠木', 'nán'],
        '榕' => ['榕荫', 'róng'],
        '桐' => ['梧桐', 'tóng'],
        '禾' => ['嘉禾', 'hé'],
        '秋' => ['秋实', 'qiū'],
        '春' => ['春和', 'chūn'],
        '洲' => ['洲渚', 'zhōu'],
        '航' => ['航行', 'háng'],
    ];

    /** 不宜成对的组合：同字已由生成逻辑排除，这里放同音或不成词的情况。 */
    private const ZIHAO_BLOCK = ['达达' => 1, '通通' => 1, '顺顺' => 1, '安安' => 1, '中中' => 1];

    /**
     * 字号候选池。由首词素 × 次词素组合而成，去同字、去不成词的组合。
     *
     * 遍历顺序是「偏移量做外层、首词素下标做内层」，保证 cap 用尽时首词素仍覆盖全表；
     * 若按首词素外层枚举并提前退出，候选会全部挤在表头的少数几个字上。
     */
    public static function zihaoPool(int $cap = 600): array
    {
        $heads = array_keys(self::ZIHAO_HEAD);
        $tails = array_keys(self::ZIHAO_TAIL);
        $nh = count($heads);
        $nt = count($tails);
        $rows = [];
        for ($d = 0; $d < $nt; $d++) {
            for ($i = 0; $i < $nh; $i++) {
                $h = $heads[$i];
                $t = $tails[($i + $d) % $nt];
                if ($h === $t) {
                    continue;
                }
                $name = $h . $t;
                if (isset(self::ZIHAO_BLOCK[$name])) {
                    continue;
                }
                // 拼音随词素表自带：商号用字（信、德、仁、义…）不在宝宝字库里，
                // 字号不该依赖宝宝字库的五行与笔画体系，故不经 qm_char 取拼音。
                $py = trim(self::ZIHAO_HEAD[$h][1] . ' ' . self::ZIHAO_TAIL[$t][1]);
                $rows[] = self::row($name, $py, sprintf(
                    '「%s」取%s之意，「%s」取%s之意。',
                    $h, self::ZIHAO_HEAD[$h][0], $t, self::ZIHAO_TAIL[$t][0]
                ));
                if (count($rows) >= $cap) {
                    break 2;
                }
            }
        }
        return $rows;
    }

    /** 公司名候选池 */
    public static function gongsiPool(string $hangye): array
    {
        // 行业标签是「科技数码」这类四字类目名，直接拼进名称会读成「引心科技数码有限公司」。
        // 取名只取前两字作行业词（科技数码→科技、餐饮美食→餐饮），类目全称仍用于分类与说明。
        $hy = $hangye === '' ? '' : mb_substr($hangye, 0, 2);
        $rows = [];
        foreach (self::zihaoPool(240) as $z) {
            foreach (array_slice(self::ORG_SUFFIX, 0, 2) as $o) {
                $rows[] = self::row($z['name'] . $hy . $o, $z['pinyin'],
                    $z['note'] . '行业词取「' . $hy . '」（' . $hangye . '），组织形式用「' . $o . '」。');
            }
        }
        return self::dedupe($rows);
    }

    /** 店铺名候选池 */
    public static function dianpuPool(string $hangye): array
    {
        $rows = [];
        foreach (self::zihaoPool(200) as $z) {
            foreach (self::SHOP_SUFFIX as $s) {
                $rows[] = self::row($z['name'] . $s, $z['pinyin'] . ' ' . $s,
                    $z['note'] . '后缀「' . $s . '」是' . $hangye . '门店常见业态用字。');
            }
        }
        return self::dedupe($rows);
    }

    /** 品牌名候选池 */
    public static function pinpaiPool(): array
    {
        $rows = [];
        foreach (self::zihaoPool(400) as $z) {
            $rows[] = self::row($z['name'], $z['pinyin'],
                $z['note'] . '两字品牌名短、易记、易做标识；申请商标前需另做近似检索。');
        }
        return self::dedupe($rows);
    }

    /**
     * 商标名候选池。商标名的核心约束是「显著性」——不能是通用名称、不能直接描述商品功能。
     * 因此这里只用与商品本身无关的字号组合，并在说明里点出显著性判断点。
     */
    public static function shangbiaoPool(int $class): array
    {
        $label = self::NICE[$class][0] ?? '';
        $rows = [];
        foreach (self::zihaoPool(160) as $z) {
            $rows[] = self::row($z['name'], $z['pinyin'],
                '「' . $z['name'] . '」与第 ' . $class . ' 类' . $label . '商品无直接描述关系，具备显著性基础；'
                . $z['note'] . '是否可注册仍需做近似检索。');
        }
        return self::dedupe($rows);
    }
}
