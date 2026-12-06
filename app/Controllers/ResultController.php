<?php
/**
 * 结果页与支付链路。
 * 订单状态由服务端维护，前端轮询查询；支付回调需验签。
 */
final class ResultController
{
    private function loadOrder(string $orderNo): array
    {
        if (!preg_match('/^[A-Z0-9]{10,24}$/', $orderNo)) {
            http_response_code(404);
            view('errors/404', ['title' => '订单不存在']);
            exit;
        }
        $order = Db::one('SELECT * FROM qm_order WHERE order_no = ?', [$orderNo]);
        if (!$order) {
            http_response_code(404);
            view('errors/404', ['title' => '订单不存在']);
            exit;
        }
        return $order;
    }

    public function show(array $params): void
    {
        $order = $this->loadOrder($params['order_no']);
        $bazi = json_decode((string) $order['bazi_json'], true) ?: [];
        $free = json_decode((string) $order['free_json'], true) ?: [];
        $paid = json_decode((string) $order['paid_json'], true) ?: [];
        $unlocked = (int) $order['status'] === 1;
        $sceneMeta = QimingController::SCENES[$order['scene']] ?? ['title' => '起名', 'need_name' => false];

        view('qiming/result', [
            'title'     => $sceneMeta['title'] . '结果 · ' . app('name'),
            'robots'    => 'noindex,follow',
            'order'     => $order,
            'bazi'      => $bazi,
            'free'      => $free,
            'paid'      => $paid,
            'unlocked'  => $unlocked,
            'isTest'    => (bool) ($sceneMeta['need_name'] ?? false),
            'sceneMeta' => $sceneMeta,
            'price'     => app('price'),
        ]);
    }

    /** 获取支付串（模拟通道返回本地支付页；接入真实网关时替换此方法） */
    public function qrcode(): void
    {
        $orderNo = post('order_no');
        $channel = post('channel', 'wechat') === 'alipay' ? 'alipay' : 'wechat';
        $order = Db::one('SELECT * FROM qm_order WHERE order_no = ?', [$orderNo]);
        if (!$order) {
            json_fail('订单不存在');
        }
        if ((int) $order['status'] === 1) {
            json_fail('订单已完成支付');
        }
        $mode = app('pay_mode');

        if ($mode === 'mock') {
            // 仅本地模拟通道把 sign 交给前端（演示页需要它来"确认支付"）
            $sign = pay_sign($order['order_no'], (string) $order['amount']);
            $payUrl = url('pay/mock/' . $order['order_no'] . '?channel=' . $channel . '&sign=' . $sign);
        } elseif ($mode === 'gateway') {
            // 真实网关：签名只在服务端与网关之间流转，不回传浏览器
            $payUrl = url('pay/gateway/' . $order['order_no'] . '?channel=' . $channel);
        } else {
            json_fail('支付通道未配置，请联系站长');
            return;
        }
        json_ok([
            'order_no' => $order['order_no'],
            'amount'   => (string) $order['amount'],
            'channel'  => $channel,
            'mode'     => $mode,
            'pay_url'  => $payUrl,
        ]);
    }

    /** 支付状态轮询 */
    public function status(array $params): void
    {
        $order = Db::one('SELECT order_no, status FROM qm_order WHERE order_no = ?', [$params['order_no']]);
        if (!$order) {
            json_out(['code' => 0, 'msg' => '订单不存在']);
        }
        if ((int) $order['status'] === 1) {
            json_out(['code' => 1, 'msg' => '支付成功', 'url' => url('jieguo/' . $order['order_no'] . '/')]);
        }
        json_out(['code' => 0, 'msg' => '支付未完成']);
    }

    /** 模拟支付页：仅 mock 通道可用，生产环境一律 404 */
    public function mockPay(array $params): void
    {
        $this->requireMockMode();
        $order = Db::one('SELECT * FROM qm_order WHERE order_no = ?', [$params['order_no']]);
        if (!$order) {
            http_response_code(404);
            view('errors/404', ['title' => '订单不存在']);
            return;
        }
        $sign = get_param('sign');
        view('qiming/mock_pay', [
            'title'   => '模拟支付 · ' . app('name'),
            'robots'  => 'noindex,nofollow',
            'order'   => $order,
            'sign'    => $sign,
            'valid'   => pay_sign_verify($order['order_no'], (string) $order['amount'], $sign),
            'channel' => get_param('channel', 'wechat'),
        ]);
    }

    /** 模拟支付确认（等价于网关回调）：仅 mock 通道可用，否则等同于绕过支付 */
    public function mockConfirm(): void
    {
        if (app('pay_mode') !== 'mock') {
            json_fail('接口不可用');
            return;
        }
        $orderNo = post('order_no');
        $order = Db::one('SELECT * FROM qm_order WHERE order_no = ?', [$orderNo]);
        if (!$order) {
            json_fail('订单不存在');
        }
        if (!pay_sign_verify($order['order_no'], (string) $order['amount'], post('sign'))) {
            json_fail('签名校验失败');
        }
        $this->markPaid($order['order_no'], post('channel', 'mock'));
        json_ok(['url' => url('jieguo/' . $order['order_no'] . '/')]);
    }

    /** 导出已解锁的完整方案（纯文本，便于保存与打印） */
    public function export(array $params): void
    {
        $order = $this->loadOrder($params['order_no']);
        if ((int) $order['status'] !== 1) {
            http_response_code(403);
            view('errors/404', ['title' => '需要先解锁']);
            return;
        }
        $bazi = json_decode((string) $order['bazi_json'], true) ?: [];
        $paid = json_decode((string) $order['paid_json'], true) ?: [];
        $sceneMeta = QimingController::SCENES[$order['scene']] ?? ['title' => '起名', 'need_name' => false];

        $out = [];
        $out[] = $sceneMeta['title'] . '结果';
        $out[] = str_repeat('=', 44);
        $out[] = '订单号：' . $order['order_no'];
        $out[] = '姓氏：' . $order['surname'] . '　性别：' . ((int) $order['sex'] === 1 ? '男' : '女');
        $out[] = '出生时间：' . $order['birth_time'];
        if ((string) $order['birth_place'] !== '') {
            $out[] = '出生地：' . $order['birth_place'];
        }
        if (!empty($bazi['bazi'])) {
            $out[] = '八字：' . $bazi['bazi'] . '　生肖：' . ($bazi['shengxiao'] ?? '') . '　时辰：' . ($bazi['shichen'] ?? '');
        }
        if (!empty($bazi['wuxing'])) {
            $wx = [];
            foreach (['金', '木', '水', '火', '土'] as $k) {
                $wx[] = $k . ' ' . (int) ($bazi['wuxing'][$k] ?? 0);
            }
            $out[] = '五行分布：' . implode('　', $wx);
        }
        if (!empty($bazi['solar']['note'])) {
            $out[] = '真太阳时：' . $bazi['solar']['note'];
        }
        $out[] = '';
        $out[] = '导出时间：' . date('Y-m-d H:i:s');

        if (($paid['kind'] ?? 'naming') === 'test') {
            $out[] = '';
            $out[] = str_repeat('-', 44);
            $out[] = '姓名评分：' . ($paid['report']['full_name'] ?? '');
            $out[] = '总分：' . (int) ($paid['report']['score'] ?? 0);
            $out = array_merge($out, $this->dimsLines((array) ($paid['report']['dims'] ?? [])));
        } else {
            $names = (array) ($paid['names'] ?? []);
            $out[] = '';
            $out[] = '共 ' . count($names) . ' 组方案（按总分从高到低）';
            foreach ($names as $i => $n) {
                $out[] = '';
                $out[] = str_repeat('-', 44);
                $out[] = ($i + 1) . '. ' . ($n['name'] ?? '') . '　' . ($n['pinyin'] ?? '') . '　总分 ' . (int) ($n['score'] ?? 0);
                $chars = (array) ($n['chars'] ?? []);
                if ($chars) {
                    $stk = array_map(fn($c) => (int) $c['strokes'], $chars);
                    $wxs = array_map(fn($c) => (string) $c['wuxing'], $chars);
                    $out[] = '   五行：' . implode(' ', $wxs) . '　康熙笔画：' . implode('+', $stk) . '=' . array_sum($stk);
                }
                if (isset($n['metaphysics'], $n['culture'])) {
                    $out[] = '   命理 ' . (int) $n['metaphysics'] . '　文化 ' . (int) $n['culture'];
                }
                if (!empty($n['summary'])) {
                    $out[] = '   寓意：' . $n['summary'];
                }
                if (!empty($n['wuge']['grids'])) {
                    $g = [];
                    foreach ($n['wuge']['grids'] as $gname => $gd) {
                        $g[] = $gname . ' ' . (int) $gd['number'] . '（' . $gd['level'] . '·' . $gd['name'] . '）';
                    }
                    $out[] = '   五格：' . implode('　', $g) . '　三才 ' . ($n['wuge']['sancai'] ?? '');
                }
                $out = array_merge($out, $this->dimsLines((array) ($n['dims'] ?? [])));
            }
        }
        $out[] = '';
        $out[] = str_repeat('=', 44);
        $out[] = '说明：排盘与五行喜用为简化模型，结果属民俗文化参考，不构成命理结论。';

        header('Content-Type: text/plain; charset=UTF-8');
        header('Content-Disposition: attachment; filename="qiming-' . $order['order_no'] . '.txt"');
        echo implode("\r\n", $out);
        exit;
    }

    /** 把八维评分明细拼成导出文本行 */
    private function dimsLines(array $dims): array
    {
        if (!$dims) {
            return [];
        }
        $lines = [];
        foreach ($dims as $k => $d) {
            $score = $d['score'] === null ? '—' : (string) (int) $d['score'];
            $lines[] = '   ' . $k . '：' . $score . ($d['note'] ? '（' . $d['note'] . '）' : '');
        }
        return $lines;
    }

    /** 非 mock 通道下，模拟支付相关入口一律按不存在处理 */
    private function requireMockMode(): void
    {
        if (app('pay_mode') !== 'mock') {
            http_response_code(404);
            view('errors/404', ['title' => '页面不存在']);
            exit;
        }
    }

    /** 真实网关收银台：接入微信/支付宝时在此发起下单并跳转 */
    public function gateway(array $params): void
    {
        $order = Db::one('SELECT * FROM qm_order WHERE order_no = ?', [$params['order_no']]);
        if (!$order) {
            http_response_code(404);
            view('errors/404', ['title' => '订单不存在']);
            return;
        }
        view('qiming/gateway_pay', [
            'title'   => '支付 · ' . app('name'),
            'robots'  => 'noindex,nofollow',
            'order'   => $order,
            'channel' => get_param('channel', 'wechat') === 'alipay' ? 'alipay' : 'wechat',
        ]);
    }

    /** 真实网关异步通知入口（预留）：验签通过后置位订单 */
    public function notify(): void
    {
        $raw = file_get_contents('php://input') ?: '';
        $data = json_decode($raw, true) ?: $_POST;
        $orderNo = (string) ($data['order_no'] ?? '');
        $order = Db::one('SELECT * FROM qm_order WHERE order_no = ?', [$orderNo]);
        if (!$order) {
            json_out(['code' => 404, 'msg' => 'order not found']);
        }
        if (!pay_sign_verify($order['order_no'], (string) $order['amount'], (string) ($data['sign'] ?? ''))) {
            json_out(['code' => 403, 'msg' => 'bad sign']);
        }
        $this->markPaid($orderNo, (string) ($data['channel'] ?? 'gateway'));
        json_out(['code' => 0, 'msg' => 'success']);
    }

    private function markPaid(string $orderNo, string $channel): void
    {
        $now = date('Y-m-d H:i:s');
        Db::update('qm_order', [
            'status'      => 1,
            'pay_channel' => mb_substr($channel, 0, 16),
            'paid_at'     => $now,
            'updated_at'  => $now,
        ], 'order_no = ? AND status = 0', [$orderNo]);
    }
}
