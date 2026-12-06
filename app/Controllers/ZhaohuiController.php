<?php
/**
 * 订单找回：凭订单号直接回到结果页；忘记订单号时可用姓氏 + 出生日期检索。
 * 结果页链接即访问凭据，因此检索入口做同 IP 限流，避免被批量枚举。
 */
final class ZhaohuiController
{
    private const MAX_PER_MINUTE = 10;

    /** 同 IP 每分钟查询次数限流（滑动窗口） */
    private function allow(): bool
    {
        $file = sys_get_temp_dir() . '/qm_zhaohui_' . md5(client_ip()) . '.txt';
        $now = time();
        $hits = [];
        if (is_file($file)) {
            foreach (explode(',', (string) @file_get_contents($file)) as $t) {
                if ((int) $t > $now - 60) {
                    $hits[] = (int) $t;
                }
            }
        }
        if (count($hits) >= self::MAX_PER_MINUTE) {
            return false;
        }
        $hits[] = $now;
        @file_put_contents($file, implode(',', $hits), LOCK_EX);
        return true;
    }

    public function index(): void
    {
        view('zhaohui/index', [
            'title'  => '找回我的起名结果 · ' . app('name'),
            'robots' => 'noindex,follow',
            'error'  => '',
            'rows'   => [],
            'q'      => ['order_no' => '', 'surname' => '', 'birth_date' => ''],
        ]);
    }

    public function find(): void
    {
        csrf_verify();
        $q = [
            'order_no'   => strtoupper(trim(post('order_no'))),
            'surname'    => trim(post('surname')),
            'birth_date' => trim(post('birth_date')),
        ];
        $error = '';
        $rows = [];

        if (!$this->allow()) {
            $error = '查询过于频繁，请稍后再试。';
        } elseif ($q['order_no'] !== '') {
            if (!preg_match('/^[A-Z0-9]{10,24}$/', $q['order_no'])) {
                $error = '订单号格式不正确，请核对后重试。';
            } else {
                $order = Db::one('SELECT order_no FROM qm_order WHERE order_no = ?', [$q['order_no']]);
                if ($order) {
                    redirect('jieguo/' . $order['order_no'] . '/');
                    return;
                }
                $error = '未找到该订单号对应的记录。';
            }
        } elseif ($q['surname'] !== '' && $q['birth_date'] !== '') {
            if (!preg_match('/^[\x{4e00}-\x{9fa5}]{1,2}$/u', $q['surname'])) {
                $error = '请输入 1–2 个汉字的姓氏。';
            } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $q['birth_date'])) {
                $error = '请选择正确的出生日期。';
            } else {
                $rows = Db::all(
                    'SELECT order_no, scene, surname, birth_time, status, created_at FROM qm_order
                     WHERE surname = ? AND birth_time LIKE ? ORDER BY id DESC LIMIT 20',
                    [$q['surname'], $q['birth_date'] . '%']
                );
                if (!$rows) {
                    $error = '未找到匹配的订单，请确认姓氏与出生日期是否与下单时一致。';
                }
            }
        } else {
            $error = '请输入订单号，或同时填写姓氏与出生日期。';
        }

        view('zhaohui/index', [
            'title'  => '找回我的起名结果 · ' . app('name'),
            'robots' => 'noindex,follow',
            'error'  => $error,
            'rows'   => $rows,
            'q'      => $q,
        ]);
    }
}
