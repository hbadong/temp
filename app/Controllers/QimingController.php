<?php
/**
 * 起名与姓名测试：表单展示 + 提交处理。
 * 提交后立即排盘、生成方案并落单，返回不可枚举的订单号供结果页使用。
 */
final class QimingController
{
    public const SCENES = [
        'bbqm' => [
            'title' => '宝宝起名',
            'h1'    => '宝宝起名',
            'desc'  => '结合生辰八字与五行喜用，从本地字库中筛选并打分排序，生成可解释的名字方案。',
            'need_name' => false,
        ],
        'bzqm' => [
            'title' => '八字起名',
            'h1'    => '八字起名',
            'desc'  => '以立春换年、节气换月的四柱排盘为基准，优先补益喜用五行。',
            'need_name' => false,
        ],
        'zyqm' => [
            'title' => '周易起名',
            'h1'    => '周易起名',
            'desc'  => '在八字喜用基础上叠加卦象偏好，生成兼具音形义的名字方案。',
            'need_name' => false,
        ],
        'xmpd' => [
            'title' => '姓名测试打分',
            'h1'    => '姓名测试打分',
            'desc'  => '输入已有姓名与出生信息，按音韵、字义、五行、五格、生肖、字形六维给出评分与逐项分析。',
            'need_name' => true,
        ],
    ];

    public function form(string $scene): void
    {
        if (!isset(self::SCENES[$scene])) {
            http_response_code(404);
            view('errors/404', ['title' => '页面不存在']);
            return;
        }
        view('qiming/form', [
            'title'  => self::SCENES[$scene]['title'] . ' · ' . app('name'),
            'scene'  => $scene,
            'meta'   => self::SCENES[$scene],
            'price'  => app('price'),
            'hotChars' => Db::all("SELECT `char`, wuxing FROM qm_char WHERE status = 1 AND is_common = 1 ORDER BY id LIMIT 18"),
        ]);
    }

    /** 收集并校验公共入参 */
    private function collect(): array
    {
        csrf_verify();
        $scene = post('scene', 'bbqm');
        if (!isset(self::SCENES[$scene])) {
            json_fail('未知的业务类型');
        }
        $surname = post('surname');
        $meta = self::SCENES[$scene];

        if ($meta['need_name']) {
            // 姓名测试：姓氏 + 名字分开录入
            if (!preg_match('/^[\x{4e00}-\x{9fa5}]{1,2}$/u', $surname)) {
                json_fail('请输入 1–2 个汉字的姓氏');
            }
            $givenName = post('given_name');
            if (!preg_match('/^[\x{4e00}-\x{9fa5}]{1,2}$/u', $givenName)) {
                json_fail('请输入 1–2 个汉字的名字');
            }
        } else {
            if (!preg_match('/^[\x{4e00}-\x{9fa5}]{1,2}$/u', $surname)) {
                json_fail('请输入 1–2 个汉字的姓氏');
            }
            $givenName = '';
        }

        $date = post('birth_date');
        $hour = post('birth_hour');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            json_fail('请选择出生日期');
        }
        if ($hour === '' || (int) $hour < 0 || (int) $hour > 23) {
            json_fail('请选择出生时辰');
        }
        $ts = strtotime($date . ' ' . sprintf('%02d:00:00', (int) $hour));
        if ($ts === false || $ts > time()) {
            json_fail('出生时间不合法');
        }
        if ($ts < strtotime('1900-01-01')) {
            json_fail('暂只支持 1900 年以后的出生时间');
        }

        $sex = post('sex', '1') === '0' ? 0 : 1;
        $fixed = post('fixed_chars');
        $fixedChars = [];
        if (!$meta['need_name'] && $fixed !== '') {
            $fixedChars = preg_split('//u', preg_replace('/[^\x{4e00}-\x{9fa5}]/u', '', $fixed), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $fixedChars = array_slice($fixedChars, 0, 1);
        }

        return [
            'scene'      => $scene,
            'surname'    => $surname,
            'given_name' => $givenName,
            'datetime'   => date('Y-m-d H:i', $ts),
            'sex'        => $sex,
            'place'      => mb_substr(post('birth_place'), 0, 32),
            'length'     => post('name_length', '2') === '1' ? 1 : 2,
            'fixed'      => $fixedChars,
        ];
    }

    public function submit(): void
    {
        $in = $this->collect();
        $bazi = Bazi::compute($in['datetime']);

        $isTest = self::SCENES[$in['scene']]['need_name'];
        $freeLimit = (int) app('free_sample');
        $paidTotal = (int) app('paid_total');

        if ($isTest) {
            $report = self::scoreExistingName($in, $bazi);
            $free = ['report' => $report];
            $paid = ['report' => $report];
        } else {
            $names = NameGenerator::generate([
                'surname' => $in['surname'],
                'sex'     => $in['sex'] === 1 ? 'm' : 'f',
                'bazi'    => $bazi,
                'length'  => $in['length'],
                'fixed'   => $in['fixed'],
                'limit'   => $paidTotal,
            ]);
            if (!$names) {
                json_fail('字库中未找到符合条件的用字，请调整条件后重试');
            }
            $free = ['samples' => array_slice($names, 0, $freeLimit), 'total' => count($names)];
            $paid = ['names' => $names, 'total' => count($names)];
        }

        $now = date('Y-m-d H:i:s');
        $orderNo = make_order_no();
        Db::insert('qm_order', [
            'order_no'    => $orderNo,
            'scene'       => $in['scene'],
            'surname'     => $in['surname'],
            'sex'         => $in['sex'],
            'birth_time'  => $in['datetime'],
            'birth_place' => $in['place'],
            'amount'      => app('price'),
            'status'      => 0,
            'bazi_json'   => json_encode($bazi, JSON_UNESCAPED_UNICODE),
            'free_json'   => json_encode($free, JSON_UNESCAPED_UNICODE),
            'paid_json'   => json_encode($paid, JSON_UNESCAPED_UNICODE),
            'ip'          => client_ip(),
            'ua'          => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
            'created_at'  => $now,
            'updated_at'  => $now,
        ]);

        json_ok([
            'order_no' => $orderNo,
            'redirect' => url('jieguo/' . $orderNo . '/'),
        ]);
    }

    /** 对已有姓名打分（姓名测试场景） */
    public static function scoreExistingName(array $in, array $bazi): array
    {
        $all = NameGenerator::loadChars();
        $poems = NameGenerator::loadPoems();
        $nameChars = preg_split('//u', $in['given_name'], -1, PREG_SPLIT_NO_EMPTY) ?: [];

        // 姓氏走统一解析（字库 → 姓氏笔画表）
        [$surData, $surStrokes, $surComplete] = NameGenerator::surnameData($in['surname']);

        $nameData = [];
        $nameStrokes = [];
        $missing = [];
        foreach ($nameChars as $c) {
            if (!isset($all[$c])) {
                $missing[] = $c;
                continue;
            }
            $nameData[] = $all[$c];
            $nameStrokes[] = (int) $all[$c]['kangxi_strokes'];
        }
        $wuge = ($surComplete && !$missing && $nameStrokes && !in_array(0, $nameStrokes, true))
            ? Kangxi::wuge($surStrokes, $nameStrokes)
            : null;
        $namePoems = [];
        foreach ($nameChars as $c) {
            if (isset($poems[$c])) {
                $namePoems[$c] = $poems[$c];
            }
        }
        if (!$nameData) {
            return [
                'full_name'  => $in['surname'] . $in['given_name'],
                'surname'    => $in['surname'],
                'given_name' => $in['given_name'],
                'chars'      => [],
                'wuge'       => null,
                'score'      => 0,
                'dims'       => [],
                'tags'       => [],
                'poems'      => [],
                'missing'    => $missing,
                'scorable'   => false,
                'summary'    => '名字中的字均未收录于站内字库，暂时无法评分。'
                    . '可先在「字库检索」中确认用字是否收录，或使用起名功能另选名字。',
            ];
        }

        $score = NameScorer::score($surData, $nameData, $wuge, $bazi, $namePoems);

        return [
            'full_name'  => $in['surname'] . $in['given_name'],
            'surname'    => $in['surname'],
            'given_name' => $in['given_name'],
            'chars'      => array_map(static fn($d) => [
                'char' => $d['char'], 'pinyin' => $d['pinyin'], 'wuxing' => $d['wuxing'],
                'strokes' => (int) $d['kangxi_strokes'], 'meaning' => $d['meaning'],
            ], $nameData),
            'wuge'       => $wuge,
            'score'      => $score['total'],
            'dims'       => $score['dims'],
            'tags'       => $score['tags'],
            'poems'      => $namePoems,
            'missing'    => $missing,
            'scorable'   => true,
            'summary'    => NameGenerator::summary($nameData, $namePoems),
        ];
    }
}
