<?php
declare(strict_types=1);

/** 载入 .env（若存在）。格式 KEY=VALUE，忽略 # 注释行。 */
(function (): void {
    $file = __DIR__ . '/../.env';
    if (!is_file($file)) {
        return;
    }
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
            continue;
        }
        [$k, $v] = explode('=', $line, 2);
        $k = trim($k);
        $v = trim($v, " \t\"'");
        if ($k !== '' && getenv($k) === false) {
            putenv($k . '=' . $v);
            $_ENV[$k] = $v;
        }
    }
})();

require __DIR__ . '/Config.php';
require __DIR__ . '/Db.php';
require __DIR__ . '/helpers.php';
require __DIR__ . '/Router.php';

date_default_timezone_set(Config::get('app.timezone', 'Asia/Shanghai'));

// 不对外暴露 PHP 版本号（等价于 php.ini 的 expose_php = Off）。
// 放在 debug 分支之外：暴露版本号与调试开关无关，两种情况都不该露。
if (PHP_SAPI !== 'cli') {
    header_remove('X-Powered-By');
}

// 真实支付通道必须显式配置签名密钥：默认值等于公开密钥，订单可被离线伪造
if (PHP_SAPI !== 'cli'
    && Config::get('app.pay_mode') !== 'mock'
    && Config::get('app.pay_sign_key') === 'change-me-in-production') {
    http_response_code(500);
    exit('支付签名密钥未配置：启用真实支付通道前请先设置 QM_PAY_SIGN_KEY。');
}

if (Config::get('app.debug')) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(E_ALL & ~E_DEPRECATED);
}

// 会话不再在这里无条件启动：内容站的绝大多数请求（爬虫要抓的上万个内容页）根本用不到会话，
// 却要为此付出一次会话文件读写，响应还会带上 Set-Cookie，使下游任何缓存都无法复用。
// 改为按需启动——见 helpers.php 的 session_boot()，CSRF 令牌与后台登录会调它。

/** 按需加载 Engine / Controllers 下的类 */
spl_autoload_register(function (string $class): void {
    foreach (['Engine', 'Controllers', ''] as $dir) {
        $path = __DIR__ . ($dir ? '/' . $dir : '') . '/' . $class . '.php';
        if (is_file($path)) {
            require $path;
            return;
        }
    }
});
