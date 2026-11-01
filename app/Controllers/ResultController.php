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
        $sign = pay_sign($order['order_no'], (string) $order['amount']);
        $mode = app('pay_mode');

        if ($mode === 'mock') {
            $payUrl = url('pay/mock/' . $order['order_no'] . '?channel=' . $channel . '&sign=' . $sign);
        } else {
            // 真实网关接入点：调用微信/支付宝下单接口，返回其二维码或收银台地址
            $payUrl = url('pay/gateway/' . $order['order_no'] . '?channel=' . $channel);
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

    /** 模拟支付页：仅用于本地演示，生产环境请删除该路由 */
    public function mockPay(array $params): void
    {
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

    /** 模拟支付确认（等价于网关回调），演示用 */
    public function mockConfirm(): void
    {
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
