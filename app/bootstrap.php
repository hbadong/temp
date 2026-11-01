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

if (Config::get('app.debug')) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(E_ALL & ~E_DEPRECATED);
}

if (PHP_SAPI !== 'cli' && session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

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
