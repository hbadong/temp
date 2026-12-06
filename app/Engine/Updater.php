<?php
/**
 * 版本与更新检查。
 *
 * 本地版本来自项目根的 version.json（随仓库分发，记录发布时的版本号与提交）；
 * 远端版本通过 GitHub API 查询目标仓库分支的最新提交。
 *
 * 检查结果写入缓存文件，默认 6 小时内不重复请求：匿名调用 GitHub API 每小时只有 60 次额度，
 * 而「进入后台就查一次」在多人同时用时会很快打满，之后连正常检查都会失败。
 */
final class Updater
{
    /** 检查结果缓存时长（秒） */
    private const TTL = 21600;

    /** 本地版本信息 */
    public static function local(): array
    {
        $file = dirname(__DIR__, 2) . '/version.json';
        $data = [];
        if (is_file($file)) {
            $decoded = json_decode((string) @file_get_contents($file), true);
            if (is_array($decoded)) {
                $data = $decoded;
            }
        }
        $commit = isset($data['commit']) && is_string($data['commit']) ? $data['commit'] : '';
        // Git 部署时以实际 HEAD 为准：自动升级后无需改写 version.json 也不会误报「有新版本」
        $head = self::gitHead();
        if ($head !== '') {
            $commit = $head;
        }
        return [
            'version' => isset($data['version']) && is_string($data['version']) ? $data['version'] : '未知',
            'commit'  => $commit,
            'date'    => isset($data['date']) && is_string($data['date']) ? $data['date'] : '',
            'channel' => isset($data['channel']) && is_string($data['channel']) ? $data['channel'] : '',
        ];
    }

    /** 远端仓库与分支（可用 QM_UPDATE_REPO / QM_UPDATE_BRANCH 覆盖） */
    public static function target(): array
    {
        $repo = trim((string) (getenv('QM_UPDATE_REPO') ?: 'hbadong/temp'));
        if (!preg_match('#^[\w.\-]+/[\w.\-]+$#', $repo)) {
            $repo = 'hbadong/temp';
        }
        $branch = trim((string) (getenv('QM_UPDATE_BRANCH') ?: 'qiming-mvp'));
        if ($branch === '') {
            $branch = 'qiming-mvp';
        }
        return [$repo, $branch];
    }

    private static function cacheFile(): string
    {
        $dir = getenv('QM_CACHE_DIR') ?: sys_get_temp_dir();
        return rtrim($dir, '/') . '/qiming_update_check.json';
    }

    /**
     * 检查更新。
     * @param bool $force 忽略缓存强制重查
     * @return array{ok:bool,reason:string,checked_at:int,cached:bool,local:array,remote:?array,has_update:bool}
     */
    public static function check(bool $force = false): array
    {
        $local = self::local();
        $file = self::cacheFile();
        if (!$force && is_file($file) && (time() - (int) @filemtime($file)) < self::TTL) {
            $cached = json_decode((string) @file_get_contents($file), true);
            if (is_array($cached) && array_key_exists('ok', $cached)) {
                $cached['cached'] = true;
                // 本地版本可能被手动更新过，以文件为准重新取一次
                $cached['local'] = $local;
                if (is_array($cached['remote'] ?? null) && $local['commit'] !== '') {
                    $cached['has_update'] = !str_starts_with((string) $cached['remote']['sha'], $local['commit']);
                }
                return $cached;
            }
        }
        $result = self::fetch($local);
        @file_put_contents(
            $file,
            json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            LOCK_EX
        );
        return $result;
    }

    /** 实际请求 GitHub API */
    private static function fetch(array $local): array
    {
        [$repo, $branch] = self::target();
        $base = [
            'ok' => false, 'reason' => '', 'checked_at' => time(), 'cached' => false,
            'local' => $local, 'remote' => null, 'has_update' => false,
            'repo' => $repo, 'branch' => $branch,
        ];
        $url = sprintf('https://api.github.com/repos/%s/commits?sha=%s&per_page=1', $repo, rawurlencode($branch));
        $body = self::httpJson($url);
        if ($body === null) {
            $base['reason'] = '无法连接 GitHub：服务器可能未开通外网，或请求超时。';
            return $base;
        }
        if (!isset($body[0]['sha'])) {
            $base['reason'] = 'GitHub 返回异常：' . (string) ($body['message'] ?? '未返回提交信息（仓库或分支可能不存在）');
            return $base;
        }
        $c = $body[0];
        $sha = (string) $c['sha'];
        $message = trim((string) ($c['commit']['message'] ?? ''));
        $base['ok'] = true;
        $base['remote'] = [
            'sha'     => $sha,
            'short'   => substr($sha, 0, 7),
            'title'   => explode("\n", $message)[0],
            'message' => $message,
            'author'  => (string) ($c['commit']['author']['name'] ?? ''),
            'date'    => (string) ($c['commit']['author']['date'] ?? ''),
            'url'     => (string) ($c['html_url'] ?? ''),
        ];
        // 本地没有记录提交号时无法比较，此时不提示更新，避免误报
        $base['has_update'] = $local['commit'] !== '' && !str_starts_with($sha, $local['commit']);
        return $base;
    }

    /** GET 一个 URL 并解析 JSON；失败返回 null */
    private static function httpJson(string $url): ?array
    {
        $headers = ['User-Agent: qiming-mvp-update-check', 'Accept: application/vnd.github+json'];
        $token = trim((string) (getenv('QM_UPDATE_TOKEN') ?: ''));
        if ($token !== '') {
            // 配了令牌可以把额度从 60 次/时提到 5000 次/时，私有仓库也必须带
            $headers[] = 'Authorization: Bearer ' . $token;
        }
        $raw = null;
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER     => $headers,
                CURLOPT_TIMEOUT        => 8,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_FOLLOWLOCATION => true,
            ]);
            $out = curl_exec($ch);
            curl_close($ch);
            if (is_string($out) && $out !== '') {
                $raw = $out;
            }
        }
        if ($raw === null) {
            // 没装 cURL 时的退路；allow_url_fopen 关闭则同样拿不到
            $ctx = stream_context_create(['http' => [
                'method' => 'GET', 'header' => implode("\r\n", $headers),
                'timeout' => 8, 'ignore_errors' => true,
            ]]);
            $out = @file_get_contents($url, false, $ctx);
            if (is_string($out) && $out !== '') {
                $raw = $out;
            }
        }
        if ($raw === null) {
            return null;
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : null;
    }

    /** 清除检查缓存（后台「立即检查」用） */
    public static function clearCache(): void
    {
        @unlink(self::cacheFile());
    }

    /**
     * 只读缓存，不发请求。
     * 后台导航需要在每个页面显示「有新版本」小红点，若为此在每个请求里都调 check()，
     * 缓存过期后的第一次访问就要在页面渲染里等一次外部请求（最长 8 秒）。
     * 导航只读已有结论，真正的检查交给系统页与「立即检查」。
     */
    public static function peek(): ?array
    {
        $file = self::cacheFile();
        if (!is_file($file)) {
            return null;
        }
        $cached = json_decode((string) @file_get_contents($file), true);
        return is_array($cached) && array_key_exists('ok', $cached) ? $cached : null;
    }

    /** 项目根目录 */
    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    /** 执行外部命令，返回 [退出码, 合并后的输出] */
    private static function run(string $cmd): array
    {
        if (!function_exists('exec')) {
            return [-1, 'PHP 已禁用 exec()，无法执行外部命令'];
        }
        $out = [];
        $code = 1;
        @exec($cmd . ' 2>&1', $out, $code);
        return [$code, trim(implode("\n", $out))];
    }

    /** 当前 Git HEAD 短 sha；非 Git 部署或读取失败时返回空串 */
    public static function gitHead(): string
    {
        static $head = null;
        if ($head !== null) {
            return $head;
        }
        $head = '';
        if (!is_dir(self::root() . '/.git')) {
            return $head;
        }
        [$code, $out] = self::run('cd ' . escapeshellarg(self::root()) . ' && git rev-parse --short=7 HEAD');
        if ($code === 0 && preg_match('/^[0-9a-f]{7,40}$/', $out)) {
            $head = $out;
        }
        return $head;
    }

    /** PHP CLI 可执行文件 */
    private static function phpBin(): string
    {
        if (defined('PHP_BINARY') && PHP_BINARY !== '' && @is_file(PHP_BINARY)) {
            return PHP_BINARY;
        }
        return 'php';
    }

    /**
     * 自动升级的前置条件。
     * 任一项不满足就只能按页面给出的命令手动升级。
     */
    public static function capabilities(): array
    {
        $root = self::root();
        $items = [];

        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
        $canExec = function_exists('exec') && !in_array('exec', $disabled, true);
        $items[] = ['label' => 'PHP 允许执行命令', 'ok' => $canExec, 'note' => $canExec ? 'exec() 可用' : 'exec() 被 disable_functions 禁用'];

        [$c, $o] = self::run('git --version');
        $hasGit = $canExec && $c === 0 && str_contains($o, 'git version');
        $items[] = ['label' => 'git 命令可用', 'ok' => $hasGit, 'note' => $hasGit ? $o : '未安装 git，或 PHP 无权执行'];

        $isRepo = is_dir($root . '/.git');
        $items[] = ['label' => '项目目录是 Git 仓库', 'ok' => $isRepo, 'note' => $isRepo ? $root : '当前为「上传覆盖」式部署，只能手动升级'];

        $remote = '';
        if ($isRepo && $hasGit) {
            [$c, $o] = self::run('cd ' . escapeshellarg($root) . ' && git config --get remote.origin.url');
            if ($c === 0) {
                $remote = $o;
            }
        }
        $items[] = ['label' => '已配置 origin 远端', 'ok' => $remote !== '', 'note' => $remote !== '' ? $remote : '未找到 origin，无法拉取代码'];

        $writable = is_writable($root) && is_writable($root . '/storage');
        $items[] = ['label' => '代码与 storage 可写', 'ok' => $writable, 'note' => $writable ? '可写入' : '项目根目录或 storage/ 不可写'];

        $ok = true;
        foreach ($items as $it) {
            if (!$it['ok']) {
                $ok = false;
            }
        }
        return ['ok' => $ok, 'items' => $items, 'remote' => $remote];
    }

    /**
     * 执行自动升级：环境校验 → 本地改动检查 → 备份配置 → git fetch → 更新代码 → 数据库迁移。
     * 代码更新失败会回滚到原提交；数据库迁移不回滚（表结构已变，回退代码反而更危险）。
     */
    public static function upgrade(bool $force = false): array
    {
        $root = self::root();
        @set_time_limit(300);
        $steps = [];
        $step = function (string $name, bool $ok, string $detail = '') use (&$steps): void {
            $steps[] = ['name' => $name, 'ok' => $ok, 'detail' => $detail];
        };
        $fail = function (string $reason, string $from = '', string $to = '') use (&$steps, $force): array {
            $res = ['ok' => false, 'steps' => $steps, 'reason' => $reason, 'from' => $from, 'to' => $to, 'at' => date('Y-m-d H:i:s')];
            self::writeLog($res + ['force' => $force]);
            return $res;
        };

        $cap = self::capabilities();
        if (!$cap['ok']) {
            $bad = [];
            foreach ($cap['items'] as $it) {
                if (!$it['ok']) {
                    $bad[] = $it['label'];
                }
            }
            $step('环境检查', false, '缺少条件：' . implode('、', $bad));
            return $fail('环境不满足自动升级条件');
        }
        $step('环境检查', true, 'git、仓库、远端、执行与写权限均正常');

        $lockFile = $root . '/storage/upgrade.lock';
        $fp = @fopen($lockFile, 'c');
        if (!$fp || !flock($fp, LOCK_EX | LOCK_NB)) {
            $step('获取升级锁', false, '另一个升级正在进行');
            return $fail('升级已在进行中，请稍后再试');
        }
        $step('获取升级锁', true, '已锁定，避免并发升级');

        try {
            [, $branch] = self::target();

            [$c, $o] = self::run('cd ' . escapeshellarg($root) . ' && git status --porcelain');
            $dirty = $o !== '';
            if ($dirty && !$force) {
                $step('检查本地改动', false, '工作区有未提交改动，已停止以免覆盖。确认可丢弃后再勾选「强制覆盖」。');
                return $fail('工作区有未提交改动');
            }
            $step('检查本地改动', true, $dirty ? '工作区有改动，按强制覆盖继续' : '工作区干净');

            [$c, $o] = self::run('cd ' . escapeshellarg($root) . ' && git rev-parse --short=7 HEAD');
            $from = $c === 0 ? $o : '';
            $step('记录当前版本', $from !== '', $from !== '' ? '当前提交 ' . $from : '无法读取 HEAD');

            $bak = '';
            $envFile = $root . '/.env';
            if (is_file($envFile)) {
                $dir = $root . '/storage/backup';
                if (!is_dir($dir)) {
                    @mkdir($dir, 0755, true);
                }
                $bak = $dir . '/env-' . date('Ymd-His') . '.bak';
                if (!@copy($envFile, $bak)) {
                    $bak = '';
                }
            }
            $step('备份配置', true, $bak !== '' ? '已备份到 ' . $bak : '未发现 .env，跳过');

            [$c, $o] = self::run('cd ' . escapeshellarg($root) . ' && GIT_TERMINAL_PROMPT=0 git fetch --prune origin ' . escapeshellarg($branch));
            if ($c !== 0) {
                $step('拉取远端', false, $o !== '' ? $o : 'git fetch 返回非零退出码');
                return $fail('拉取远端失败，请检查网络或仓库凭据', $from);
            }
            $step('拉取远端', true, $o !== '' ? $o : '远端无新提交');

            [$c, $o] = self::run('cd ' . escapeshellarg($root) . ' && git rev-parse --short=7 FETCH_HEAD');
            $to = $c === 0 ? $o : '';
            if ($from !== '' && $to !== '' && $from === $to) {
                $step('对比版本', true, '远端与本地一致，无需升级');
                $res = ['ok' => true, 'steps' => $steps, 'reason' => '已是最新版本', 'from' => $from, 'to' => $to, 'at' => date('Y-m-d H:i:s')];
                self::writeLog($res + ['force' => $force]);
                return $res;
            }

            $cmd = $force ? 'git reset --hard FETCH_HEAD' : 'git merge --ff-only FETCH_HEAD';
            [$c, $o] = self::run('cd ' . escapeshellarg($root) . ' && ' . $cmd);
            if ($c !== 0) {
                $step('更新代码', false, $o);
                if ($from !== '') {
                    self::run('cd ' . escapeshellarg($root) . ' && git reset --hard ' . escapeshellarg($from));
                    $step('回滚代码', true, '已回到 ' . $from);
                }
                return $fail('更新代码失败，已尝试回滚', $from, $to);
            }
            $step('更新代码', true, ($force ? 'reset --hard' : 'merge --ff-only') . ' → ' . $to);

            [$c, $o] = self::run('cd ' . escapeshellarg($root) . ' && ' . escapeshellarg(self::phpBin()) . ' bin/install.php');
            $migrated = $c === 0;
            $step('数据库迁移', $migrated, $migrated ? 'bin/install.php 执行完成，表结构与种子数据已对齐' : $o);

            self::clearCache();
            $step('清理检查缓存', true, '下次进入后台会重新比对版本');

            $res = [
                'ok' => $migrated,
                'steps' => $steps,
                'reason' => $migrated ? '升级完成' : '代码已更新，但数据库迁移未成功，请手动执行 php bin/install.php',
                'from' => $from, 'to' => $to, 'at' => date('Y-m-d H:i:s'),
            ];
            self::writeLog($res + ['force' => $force]);
            return $res;
        } finally {
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }

    /** 最近的升级记录（新的在前） */
    public static function logs(int $limit = 20): array
    {
        $file = self::root() . '/storage/upgrade.log';
        if (!is_file($file)) {
            return [];
        }
        $lines = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines)) {
            return [];
        }
        $rows = [];
        foreach (array_reverse($lines) as $line) {
            $d = json_decode($line, true);
            if (is_array($d)) {
                $rows[] = $d;
            }
            if (count($rows) >= $limit) {
                break;
            }
        }
        return $rows;
    }

    private static function writeLog(array $entry): void
    {
        $file = self::root() . '/storage/upgrade.log';
        @file_put_contents(
            $file,
            json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n",
            FILE_APPEND | LOCK_EX
        );
    }
}
