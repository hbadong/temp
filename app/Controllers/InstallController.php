<?php
/**
 * Web 安装向导。
 *
 * 流程：环境自检 → 数据库配置 → 管理员账号 → 完成。
 *
 * 每一步都是独立请求：数据库配置写进 .env 之后，要等下一次请求由新进程重新加载才生效，
 * 所以「测试连接 + 建表 + 播种」必须在同一个请求内用按表单值新建的 PDO 完成，
 * 不能走 Db 的静态连接（它此时还持有旧配置）。
 *
 * 是否已安装只看 storage/install.lock，不查数据库：库连不上时恰恰最需要向导，
 * 若用「能不能查到 qm_admin」来判断，用户会被挡在门外。
 */
final class InstallController
{
    /** 安装锁文件 */
    private static function lockFile(): string
    {
        return dirname(__DIR__, 2) . '/storage/install.lock';
    }

    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    /** 已安装则终止向导 */
    private function guard(): void
    {
        if (!is_file(self::lockFile())) {
            return;
        }
        view('install/locked', [
            'title' => '已安装 · ' . app('name'),
            'lock'  => 'storage/install.lock',
        ], 'layouts/install');
        exit;
    }

    private function render(string $view, array $data): void
    {
        view($view, $data, 'layouts/install');
    }

    /** 第 1 步：环境自检 */
    public function index(): void
    {
        $this->guard();
        $checks = $this->envChecks();
        // 只有非可选项不通过才拦住安装：pdo_mysql / pdo_sqlite 必然有一个是缺的
        // （用户只会选其中一种驱动），cURL 缺失也只影响后台的更新检查。
        $required = array_filter($checks, static fn(array $c): bool => empty($c['optional']));
        $this->render('install/step1', [
            'title'  => '安装向导 · 环境检查',
            'step'   => 1,
            'checks' => $checks,
            'pass'   => !in_array(false, array_column($required, 'ok'), true),
        ]);
    }

    /** 环境检查项 */
    private function envChecks(): array
    {
        $root = self::root();
        $c = [];
        $c[] = [
            'name' => 'PHP 版本 ≥ 8.0',
            'ok'   => version_compare(PHP_VERSION, '8.0.0', '>='),
            'note' => '当前 ' . PHP_VERSION,
        ];
        foreach (['pdo' => 'PDO 扩展', 'mbstring' => 'mbstring 扩展', 'json' => 'JSON 扩展'] as $ext => $label) {
            $c[] = ['name' => $label, 'ok' => extension_loaded($ext), 'note' => extension_loaded($ext) ? '已启用' : '未启用'];
        }
        $c[] = [
            'name' => 'MySQL 驱动 pdo_mysql',
            'ok'   => extension_loaded('pdo_mysql'),
            'note' => extension_loaded('pdo_mysql') ? '已启用' : '未启用（选用 MySQL 时必须）',
            'optional' => true,
        ];
        $c[] = [
            'name' => 'SQLite 驱动 pdo_sqlite',
            'ok'   => extension_loaded('pdo_sqlite'),
            'note' => extension_loaded('pdo_sqlite') ? '已启用' : '未启用（选用 SQLite 时必须）',
            'optional' => true,
        ];
        $c[] = [
            'name' => 'cURL 扩展',
            'ok'   => extension_loaded('curl'),
            'note' => extension_loaded('curl') ? '已启用' : '未启用（仅影响后台「检查更新」，不影响站点运行）',
            'optional' => true,
        ];
        foreach ([
            ['storage/', $root . '/storage', '存放安装锁、SQLite 库与日志，需可写'],
            ['.env',     $root,              '安装向导要写入数据库配置'],
            ['data/',    $root . '/data',    '种子数据目录，需可读'],
        ] as [$label, $path, $why]) {
            $writable = is_dir($path) ? is_writable($path) : is_writable($path);
            $c[] = [
                'name' => "目录可写：{$label}",
                'ok'   => $writable,
                'note' => $writable ? '可写' : "不可写 —— {$why}",
            ];
        }
        foreach (['chars.json' => '字库', 'surnames.json' => '姓氏', 'poems.json' => '诗词', 'articles.json' => '文章'] as $f => $label) {
            $exists = is_file($root . '/data/' . $f);
            $c[] = [
                'name' => "种子数据：{$label}（data/{$f}）",
                'ok'   => $exists,
                'note' => $exists ? '已就绪' : '缺失，安装将跳过该部分',
            ];
        }
        return $c;
    }

    /** 第 2 步：数据库配置表单 */
    public function databaseForm(): void
    {
        $this->guard();
        $this->render('install/step2', [
            'title' => '安装向导 · 数据库配置',
            'step'  => 2,
            'f'     => [
                'driver'   => get_param('driver', 'mysql'),
                'host'     => get_param('host', '127.0.0.1'),
                'port'     => get_param('port', '3306'),
                'database' => get_param('database', 'qiming'),
                'username' => get_param('username', 'qiming'),
                'sqlite'   => get_param('sqlite', 'storage/qiming.sqlite'),
                'base_url' => get_param('base_url', ''),
            ],
        ]);
    }

    /** 第 2 步提交：测试连接 → 写 .env → 建表播种 */
    public function databaseSave(): void
    {
        $this->guard();
        csrf_verify();
        $driver = post('driver') === 'sqlite' ? 'sqlite' : 'mysql';
        $baseUrl = rtrim(post('base_url'), '/');
        if ($baseUrl !== '' && !preg_match('#^https?://#i', $baseUrl)) {
            $this->failStep2('站点地址需以 http:// 或 https:// 开头，留空则按当前访问域名自动识别。', $driver);
        }
        $conf = ['driver' => $driver, 'base_url' => $baseUrl];
        if ($driver === 'sqlite') {
            $rel = trim(post('sqlite', 'storage/qiming.sqlite'));
            if ($rel === '') {
                $rel = 'storage/qiming.sqlite';
            }
            // 只允许项目内的相对路径，避免表单被用来指定任意系统路径
            $rel = ltrim(str_replace(['..', '\\'], '', $rel), '/');
            $conf['sqlite'] = $rel;
        } else {
            $conf['host'] = trim(post('host', '127.0.0.1')) ?: '127.0.0.1';
            $conf['port'] = (string) max(1, (int) post('port', '3306'));
            $conf['database'] = trim(post('database'));
            $conf['username'] = trim(post('username'));
            $conf['password'] = (string) ($_POST['db_password'] ?? '');
            if ($conf['database'] === '' || $conf['username'] === '') {
                $this->failStep2('数据库名与用户名不能为空。', $driver);
            }
        }

        // 用表单值直接建连接测试；此时 Config 里还是旧配置，不能走 Db::pdo()
        try {
            $pdo = $this->makePdo($conf);
            $pdo->query('SELECT 1');
        } catch (Throwable $e) {
            $this->failStep2('数据库连接失败：' . $e->getMessage(), $driver);
            return;
        }

        // 连接可用才落盘配置，避免把连不上的参数写进 .env 把站点弄挂
        try {
            $this->writeEnv($conf);
        } catch (Throwable $e) {
            $this->failStep2('写入 .env 失败：' . $e->getMessage(), $driver);
            return;
        }

        // 建表 + 播种（与 CLI 安装共用同一套实现）
        $adminUser = 'admin';
        $adminPass = 'qiming@' . substr((string) random_int(100000, 999999), 0, 6);
        try {
            $result = Installer::install($pdo, $driver, self::root(), $adminUser, $adminPass);
        } catch (Throwable $e) {
            $this->failStep2('初始化数据失败：' . $e->getMessage(), $driver);
            return;
        }

        // 账号信息带到下一步由用户自行设定，这里先存一份随机会话值，避免中途刷新丢失
        session_boot();
        $_SESSION['install'] = [
            'driver'   => $driver,
            'result'   => $result,
            'seed_user'=> $adminUser,
            'seed_pass'=> $adminPass,
            'time'     => time(),
        ];
        redirect('install/admin');
    }

    /** 表单回填 + 报错 */
    private function failStep2(string $msg, string $driver): void
    {
        $this->render('install/step2', [
            'title' => '安装向导 · 数据库配置',
            'step'  => 2,
            'error' => $msg,
            'f'     => [
                'driver'   => $driver,
                'host'     => post('host', '127.0.0.1'),
                'port'     => post('port', '3306'),
                'database' => post('database', 'qiming'),
                'username' => post('username', 'qiming'),
                'sqlite'   => post('sqlite', 'storage/qiming.sqlite'),
                'base_url' => post('base_url'),
            ],
        ]);
        exit;
    }

    /** 按配置数组新建 PDO（不依赖 Config / Db 的静态状态） */
    private function makePdo(array $c): PDO
    {
        $opt = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ];
        if (($c['driver'] ?? 'mysql') === 'sqlite') {
            $path = self::root() . '/' . ($c['sqlite'] ?? 'storage/qiming.sqlite');
            $dir = dirname($path);
            if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
                throw new RuntimeException("无法创建目录 {$dir}");
            }
            $pdo = new PDO('sqlite:' . $path, null, null, $opt);
            $pdo->exec('PRAGMA foreign_keys = ON');
            return $pdo;
        }
        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            $c['host'], $c['port'], $c['database']);
        return new PDO($dsn, $c['username'], $c['password'], $opt + [PDO::ATTR_EMULATE_PREPARES => false]);
    }

    /**
     * 写入 .env：保留既有文件里的其他配置项，只覆盖本次填写的键。
     * 直接改配置文件而不是走 getenv，因为 getenv 只在当前进程有效，重启即失效。
     */
    private function writeEnv(array $c): void
    {
        $file = self::root() . '/.env';
        $kv = [];
        if (is_file($file)) {
            foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
                    continue;
                }
                [$k, $v] = explode('=', $line, 2);
                $kv[trim($k)] = $v;
            }
        }
        $kv['QM_DB_DRIVER'] = $c['driver'];
        if ($c['driver'] === 'sqlite') {
            $kv['QM_SQLITE'] = self::root() . '/' . $c['sqlite'];
        } else {
            $kv['QM_DB_HOST'] = $c['host'];
            $kv['QM_DB_PORT'] = $c['port'];
            $kv['QM_DB_NAME'] = $c['database'];
            $kv['QM_DB_USER'] = $c['username'];
            $kv['QM_DB_PASS'] = $c['password'];
            $kv['QM_DB_COLLATION'] = $kv['QM_DB_COLLATION'] ?? 'utf8mb4_unicode_ci';
        }
        if (!array_key_exists('QM_BASE_URL', $kv)) {
            $kv['QM_BASE_URL'] = $c['base_url'];
        } elseif ($c['base_url'] !== '') {
            $kv['QM_BASE_URL'] = $c['base_url'];
        }
        $kv['QM_DEBUG'] = $kv['QM_DEBUG'] ?? '1';
        $kv['QM_PAY_MODE'] = $kv['QM_PAY_MODE'] ?? 'mock';
        $kv['QM_PAY_SIGN_KEY'] = $kv['QM_PAY_SIGN_KEY'] ?? 'change-me-in-production';

        $lines = ['# 由安装向导生成于 ' . date('Y-m-d H:i:s'), ''];
        foreach ($kv as $k => $v) {
            $lines[] = $k . '=' . $v;
        }
        $tmp = $file . '.tmp';
        if (@file_put_contents($tmp, implode("\n", $lines) . "\n", LOCK_EX) === false) {
            throw new RuntimeException('临时文件写入失败，请检查项目根目录权限');
        }
        if (!@rename($tmp, $file)) {
            @unlink($tmp);
            throw new RuntimeException('无法替换 .env，请检查项目根目录权限');
        }
    }

    /** 第 3 步：管理员账号 */
    public function adminForm(): void
    {
        $this->guard();
        session_boot();
        if (empty($_SESSION['install'])) {
            redirect('install/');
        }
        $this->render('install/step3', [
            'title' => '安装向导 · 管理员账号',
            'step'  => 3,
            'inst'  => $_SESSION['install'],
        ]);
    }

    /** 第 3 步提交：创建/更新管理员账号并上锁 */
    public function adminSave(): void
    {
        $this->guard();
        csrf_verify();
        session_boot();
        if (empty($_SESSION['install'])) {
            redirect('install/');
        }
        $user = post('username');
        $pass = (string) ($_POST['password'] ?? '');
        $pass2 = (string) ($_POST['password2'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_]{3,32}$/', $user)) {
            $this->failStep3('用户名需为 3–32 位的字母、数字或下划线。', $user);
        }
        if (strlen($pass) < 8) {
            $this->failStep3('密码至少 8 位。', $user);
        }
        if ($pass !== $pass2) {
            $this->failStep3('两次输入的密码不一致。', $user);
        }
        // 上一步已经把配置写进 .env，此时可以走 Db（新进程已加载新配置）
        $pdo = Db::pdo();
        $st = $pdo->prepare('SELECT id FROM qm_admin WHERE username = ? LIMIT 1');
        $st->execute([$user]);
        $id = $st->fetchColumn();
        $hash = password_hash($pass, PASSWORD_DEFAULT);
        if ($id === false) {
            $pdo->prepare('INSERT INTO qm_admin (username, password_hash, created_at) VALUES (?,?,?)')
                ->execute([$user, $hash, date('Y-m-d H:i:s')]);
        } else {
            $pdo->prepare('UPDATE qm_admin SET password_hash = ? WHERE id = ?')->execute([$hash, $id]);
        }
        // 安装期自动创建的临时账号改名后就没用了，避免留下一个已知口令的入口
        $seed = (string) ($_SESSION['install']['seed_user'] ?? '');
        if ($seed !== '' && $seed !== $user) {
            $pdo->prepare('DELETE FROM qm_admin WHERE username = ? AND username <> ?')->execute([$seed, $user]);
        }

        // 上锁：之后访问 /install/ 只提示已安装
        $lock = self::lockFile();
        $ver = json_decode((string) @file_get_contents(self::root() . '/version.json'), true);
        @file_put_contents($lock, json_encode([
            'installed_at' => date('Y-m-d H:i:s'),
            'driver'       => $_SESSION['install']['driver'] ?? '',
            'version'      => is_array($ver) ? (string) ($ver['version'] ?? '') : '',
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n", LOCK_EX);

        $result = $_SESSION['install']['result'] ?? [];
        unset($_SESSION['install']);
        $_SESSION['install_done'] = ['user' => $user, 'result' => $result, 'at' => date('Y-m-d H:i:s')];
        PageCache::flush();
        redirect('install/done');
    }

    private function failStep3(string $msg, string $user): void
    {
        session_boot();
        $this->render('install/step3', [
            'title' => '安装向导 · 管理员账号',
            'step'  => 3,
            'error' => $msg,
            'f'     => ['username' => $user],
            'inst'  => $_SESSION['install'] ?? [],
        ]);
        exit;
    }

    /** 第 4 步：完成 */
    public function done(): void
    {
        session_boot();
        $done = $_SESSION['install_done'] ?? null;
        if (!is_file(self::lockFile())) {
            redirect('install/');
        }
        $this->render('install/done', [
            'title' => '安装完成 · ' . app('name'),
            'step'  => 4,
            'done'  => $done,
            'login' => 'admin/login',
        ]);
    }
}
