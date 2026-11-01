<?php
/** 视图输出转义 */
function e(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** 生成站内绝对路径（支持子目录部署） */
function url(string $path = '/'): string
{
    return rtrim(Config::get('app.base_url', ''), '/') . '/' . ltrim($path, '/');
}

function redirect(string $path, int $code = 302): void
{
    header('Location: ' . (preg_match('#^https?://#', $path) ? $path : url($path)), true, $code);
    exit;
}

/** 统一 JSON 输出 */
function json_out(array $payload, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function json_ok(array $data = []): void
{
    json_out(array_merge(['code' => 200, 'msg' => 'ok'], $data));
}

function json_fail(string $msg, int $code = 0): void
{
    json_out(['code' => $code, 'msg' => $msg]);
}

function post(string $key, $default = ''): string
{
    $v = $_POST[$key] ?? $default;
    return is_string($v) ? trim($v) : (string) $default;
}

function get_param(string $key, $default = ''): string
{
    $v = $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : (string) $default;
}

/** CSRF */
function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_verify(): void
{
    $token = $_POST['_csrf'] ?? '';
    if (!is_string($token) || $token === '' || !hash_equals($_SESSION['_csrf'] ?? '', $token)) {
        json_fail('请求校验失败，请刷新页面重试', 419);
    }
}

function client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

/**
 * 不可枚举的订单号：时间前缀 + 随机段，避免被遍历猜单。
 */
function make_order_no(): string
{
    return date('ymd') . strtoupper(bin2hex(random_bytes(6)));
}

/** 极简视图渲染 */
function view(string $name, array $data = [], string $layout = 'layouts/main'): void
{
    $file = __DIR__ . '/Views/' . $name . '.php';
    if (!is_file($file)) {
        throw new RuntimeException('视图不存在: ' . $name);
    }
    $data['__view'] = $file;
    $layoutFile = __DIR__ . '/Views/' . $layout . '.php';
    extract($data, EXTR_SKIP);
    ob_start();
    include $file;
    $content = ob_get_clean();
    include $layoutFile;
}

/** 分页参数 */
function page_no(): int
{
    $p = (int) get_param('page', '1');
    return $p < 1 ? 1 : $p;
}

/** 取配置的应用名等 */
function app(string $key, $default = null)
{
    return Config::get('app.' . $key, $default);
}

/** 驱动无关的随机排序片段（MySQL 用 RAND()，SQLite 用 RANDOM()） */
function sql_rand(): string
{
    return Config::get('db.driver') === 'sqlite' ? 'RANDOM()' : 'RAND()';
}

/** 支付签名：订单号 + 金额 + 密钥 */
function pay_sign(string $orderNo, string $amount): string
{
    return hash_hmac('sha256', $orderNo . '|' . $amount, (string) app('pay_sign_key'));
}

/** 校验支付签名（时序安全比较） */
function pay_sign_verify(string $orderNo, string $amount, string $sign): bool
{
    return hash_equals(pay_sign($orderNo, $amount), $sign);
}
