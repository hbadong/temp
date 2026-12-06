<?php
/** 简易后台：登录、仪表盘、订单、字库、文章、搜索词 */
final class AdminController
{
    private function auth(): void
    {
        session_boot();
        if (empty($_SESSION['admin_id'])) {
            redirect('admin/login');
        }
    }

    private function render(string $view, array $data): void
    {
        view($view, $data, 'layouts/admin');
    }

    public function loginForm(): void
    {
        session_boot();
        if (!empty($_SESSION['admin_id'])) {
            redirect('admin/');
        }
        view('admin/login', ['title' => '后台登录 · ' . app('name')]);
    }

    public function login(): void
    {
        csrf_verify();
        $user = post('username');
        $pass = (string) ($_POST['password'] ?? '');
        $row = Db::one('SELECT * FROM qm_admin WHERE username = ?', [$user]);
        if (!$row || !password_verify($pass, $row['password_hash'])) {
            view('admin/login', [
                'title' => '后台登录 · ' . app('name'),
                'error' => '用户名或密码不正确',
                'user'  => $user,
            ]);
            return;
        }
        session_regenerate_id(true);
        $_SESSION['admin_id'] = (int) $row['id'];
        $_SESSION['admin_name'] = $row['username'];
        Db::update('qm_admin', ['last_login_at' => date('Y-m-d H:i:s')], 'id = ?', [$row['id']]);
        redirect('admin/');
    }

    public function logout(): void
    {
        session_boot();
        $_SESSION = [];
        session_destroy();
        redirect('admin/login');
    }

    public function dashboard(): void
    {
        $this->auth();
        $today = date('Y-m-d');
        $stat = [
            'orders_total'  => (int) Db::value('SELECT COUNT(*) FROM qm_order'),
            'orders_paid'   => (int) Db::value('SELECT COUNT(*) FROM qm_order WHERE status = 1'),
            'orders_today'  => (int) Db::value('SELECT COUNT(*) FROM qm_order WHERE created_at LIKE ?', [$today . '%']),
            'paid_today'    => (int) Db::value('SELECT COUNT(*) FROM qm_order WHERE status = 1 AND paid_at LIKE ?', [$today . '%']),
            'revenue'       => (string) Db::value('SELECT COALESCE(SUM(amount),0) FROM qm_order WHERE status = 1'),
            'chars'         => (int) Db::value('SELECT COUNT(*) FROM qm_char WHERE status = 1'),
            'articles'      => (int) Db::value('SELECT COUNT(*) FROM qm_article'),
            'searches'      => (int) Db::value('SELECT COUNT(*) FROM qm_search_log'),
        ];
        $recent = Db::all('SELECT order_no, scene, surname, amount, status, created_at FROM qm_order ORDER BY id DESC LIMIT 10');
        $topKw = Db::all('SELECT keyword, COUNT(*) AS n FROM qm_search_log GROUP BY keyword ORDER BY n DESC LIMIT 10');
        $this->render('admin/dashboard', [
            'title'  => '仪表盘 · 后台',
            'stat'   => $stat,
            'recent' => $recent,
            'topKw'  => $topKw,
        ]);
    }

    /** 订单列表筛选条件（状态 / 业务 / 订单号或姓氏关键词） */
    private function orderFilter(): array
    {
        $where = '1 = 1';
        $bind = [];
        $status = get_param('status');
        if ($status === '0' || $status === '1') {
            $where .= ' AND status = ?';
            $bind[] = (int) $status;
        }
        $scene = get_param('scene');
        if ($scene !== '' && isset(QimingController::SCENES[$scene])) {
            $where .= ' AND scene = ?';
            $bind[] = $scene;
        }
        $kw = get_param('kw');
        if ($kw !== '') {
            $where .= ' AND (order_no LIKE ? OR surname LIKE ?)';
            $bind[] = '%' . $kw . '%';
            $bind[] = '%' . $kw . '%';
        }
        return [$where, $bind];
    }

    public function orders(): void
    {
        $this->auth();
        $page = page_no();
        $per = 20;
        [$where, $bind] = $this->orderFilter();
        $total = (int) Db::value("SELECT COUNT(*) FROM qm_order WHERE {$where}", $bind);
        $rows = Db::all(
            "SELECT * FROM qm_order WHERE {$where} ORDER BY id DESC LIMIT " . $per . ' OFFSET ' . (($page - 1) * $per),
            $bind
        );
        $this->render('admin/orders', [
            'title' => '订单管理 · 后台',
            'rows'  => $rows,
            'page'  => $page,
            'pages' => max(1, (int) ceil($total / $per)),
            'total' => $total,
            'f'     => ['status' => get_param('status'), 'scene' => get_param('scene'), 'kw' => get_param('kw')],
            'scenes'=> array_keys(QimingController::SCENES),
        ]);
    }

    /** 导出当前筛选结果为 CSV（带 BOM，Excel 直接打开不乱码） */
    public function ordersExport(): void
    {
        $this->auth();
        [$where, $bind] = $this->orderFilter();
        $rows = Db::all("SELECT order_no, scene, surname, sex, birth_time, amount, status,
                                pay_channel, paid_at, created_at
                         FROM qm_order WHERE {$where} ORDER BY id DESC LIMIT 10000", $bind);
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="orders-' . date('Ymd-His') . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['订单号', '业务', '姓氏', '性别', '出生时间', '金额', '状态', '通道', '支付时间', '创建时间']);
        foreach ($rows as $r) {
            fputcsv($out, [
                $r['order_no'], $r['scene'], $r['surname'],
                (int) $r['sex'] === 1 ? '男' : '女',
                $r['birth_time'], $r['amount'],
                (int) $r['status'] === 1 ? '已支付' : '待支付',
                $r['pay_channel'], (string) $r['paid_at'], $r['created_at'],
            ]);
        }
        fclose($out);
        exit;
    }

    /** 手工置位订单状态：补单（置已付）/ 撤销（退回待付） */
    public function orderStatus(): void
    {
        $this->auth();
        csrf_verify();
        $orderNo = post('order_no');
        $to = post('to') === '1' ? 1 : 0;
        if (!preg_match('/^[A-Z0-9]{10,24}$/', $orderNo)) {
            redirect('admin/orders/');
        }
        $now = date('Y-m-d H:i:s');
        if ($to === 1) {
            Db::update('qm_order', [
                'status' => 1, 'pay_channel' => 'manual', 'paid_at' => $now, 'updated_at' => $now,
            ], 'order_no = ? AND status = 0', [$orderNo]);
        } else {
            Db::update('qm_order', [
                'status' => 0, 'pay_channel' => '', 'paid_at' => null, 'updated_at' => $now,
            ], 'order_no = ?', [$orderNo]);
        }
        redirect('admin/orders/?kw=' . urlencode($orderNo));
    }

    public function chars(): void
    {
        $this->auth();
        $page = page_no();
        $per = 30;
        $kw = get_param('kw');
        $showAll = get_param('show') === 'all';
        $where = $showAll ? '1 = 1' : 'status = 1';
        $bind = [];
        if ($kw !== '') {
            $where .= ' AND (`char` = ? OR pinyin LIKE ? OR meaning LIKE ?)';
            $bind = [$kw, '%' . $kw . '%', '%' . $kw . '%'];
        }
        $total = (int) Db::value("SELECT COUNT(*) FROM qm_char WHERE {$where}", $bind);
        $rows = Db::all(
            "SELECT * FROM qm_char WHERE {$where} ORDER BY id LIMIT " . $per . ' OFFSET ' . (($page - 1) * $per),
            $bind
        );
        $this->render('admin/chars', [
            'title' => '字库管理 · 后台',
            'rows'  => $rows,
            'kw'    => $kw,
            'page'  => $page,
            'pages' => max(1, (int) ceil($total / $per)),
            'total' => $total,
            'showAll' => $showAll,
        ]);
    }

    /** 字库：编辑/新增表单（id=0 为新增） */
    public function charEdit(array $params): void
    {
        $this->auth();
        $id = (int) ($params['id'] ?? 0);
        $row = $id ? Db::one('SELECT * FROM qm_char WHERE id = ?', [$id]) : null;
        $this->render('admin/char_edit', ['title' => '编辑汉字 · 后台', 'row' => $row]);
    }

    /** 字库：保存（新增或更新） */
    public function charSave(): void
    {
        $this->auth();
        csrf_verify();
        $id = (int) post('id', '0');
        $char = trim(post('char'));
        if ($char === '' || !preg_match('/^[\x{4e00}-\x{9fa5}]$/u', $char)) {
            redirect('admin/chars/?err=char');
        }
        // 字频与年代感联动：era=modern 语义上就是「近年高频用字」，字频必须是最高档。
        // 否则后台把某字改成 modern 后字频仍停在 150，两个字段互相矛盾，
        // 「独特」维度的计算与页面展示会对不上。反向同理：不再算流行字时字频从 1000 回落。
        $era  = mb_substr(post('era'), 0, 32);
        $freq = max(0, (int) post('freq', '0'));
        if ($era === 'modern' && $freq < 1000) {
            $freq = 1000;
        } elseif ($era !== 'modern' && $freq >= 1000) {
            $freq = 600;
        }
        $data = [
            'char'           => $char,
            'pinyin'         => mb_substr(post('pinyin'), 0, 64),
            'strokes'        => max(0, (int) post('strokes', '0')),
            'kangxi_strokes' => max(0, (int) post('kangxi_strokes', '0')),
            'wuxing'         => mb_substr(post('wuxing'), 0, 8),
            'radical'        => mb_substr(post('radical'), 0, 8),
            'radical_key'    => mb_substr(post('radical_key'), 0, 8),
            'gender'         => mb_substr(post('gender'), 0, 8),
            'is_common'      => post('is_common') === '1' ? 1 : 0,
            'meaning'        => mb_substr(post('meaning'), 0, 500),
            'wuxing_method'  => mb_substr(post('wuxing_method'), 0, 32),
            'freq'           => $freq,
            'imagery'        => mb_substr(post('imagery'), 0, 200),
            'polarity'       => mb_substr(post('polarity'), 0, 16),
            'structure'      => mb_substr(post('structure'), 0, 16),
            'semantic'       => mb_substr(post('semantic'), 0, 200),
            'tone'           => mb_substr(post('tone'), 0, 16),
            'era'            => $era,
            'status'         => post('status', '1') === '1' ? 1 : 0,
        ];
        if ($id > 0) {
            Db::update('qm_char', $data, 'id = ?', [$id]);
        } else {
            if (Db::value('SELECT id FROM qm_char WHERE char = ?', [$char])) {
                redirect('admin/chars/?err=dup');
            }
            $data['created_at'] = date('Y-m-d H:i:s');
            Db::insert('qm_char', $data);
        }
        PageCache::flush();
        redirect('admin/chars/');
    }

    /** 字库：上架 / 下架（软删除，页面只展示上架字，可随时恢复） */
    public function charStatus(): void
    {
        $this->auth();
        csrf_verify();
        $id = (int) post('id', '0');
        $to = post('to') === '1' ? 1 : 0;
        if ($id > 0) {
            Db::update('qm_char', ['status' => $to], 'id = ?', [$id]);
            PageCache::flush();
        }
        redirect('admin/chars/' . (post('to') === '1' ? '?show=all' : ''));
    }

    public function articles(): void
    {
        $this->auth();
        $page = page_no();
        $per = 20;
        $where = '1 = 1';
        $bind = [];
        $kw = get_param('kw');
        if ($kw !== '') {
            $where .= ' AND (title LIKE ? OR slug LIKE ?)';
            $bind[] = '%' . $kw . '%';
            $bind[] = '%' . $kw . '%';
        }
        $cat = get_param('category');
        if ($cat !== '') {
            $where .= ' AND category = ?';
            $bind[] = $cat;
        }
        $st = get_param('status');
        if ($st === '0' || $st === '1') {
            $where .= ' AND status = ?';
            $bind[] = (int) $st;
        }
        $total = (int) Db::value("SELECT COUNT(*) FROM qm_article WHERE {$where}", $bind);
        $rows = Db::all(
            "SELECT * FROM qm_article WHERE {$where} ORDER BY id DESC LIMIT " . $per . ' OFFSET ' . (($page - 1) * $per),
            $bind
        );
        $cats = Db::all("SELECT DISTINCT category FROM qm_article WHERE category <> '' ORDER BY category");
        $this->render('admin/articles', [
            'title' => '文章管理 · 后台',
            'rows'  => $rows,
            'page'  => $page,
            'pages' => max(1, (int) ceil($total / $per)),
            'total' => $total,
            'cats'  => array_column($cats, 'category'),
            'f'     => ['kw' => $kw, 'category' => $cat, 'status' => $st],
        ]);
    }

    public function articleEdit(array $params): void
    {
        $this->auth();
        $id = (int) ($params['id'] ?? 0);
        $row = $id ? Db::one('SELECT * FROM qm_article WHERE id = ?', [$id]) : null;
        $this->render('admin/article_edit', ['title' => '编辑文章 · 后台', 'row' => $row]);
    }

    public function articleSave(): void
    {
        $this->auth();
        csrf_verify();
        $id = (int) post('id', '0');
        $data = [
            'title'    => mb_substr(post('title'), 0, 160),
            'category' => mb_substr(post('category', 'zhishi'), 0, 32),
            'summary'  => mb_substr(post('summary'), 0, 300),
            'content'  => (string) ($_POST['content'] ?? ''),
            'status'   => post('status', '1') === '1' ? 1 : 0,
        ];
        if ($data['title'] === '') {
            redirect('admin/articles');
        }
        if ($id > 0) {
            Db::update('qm_article', $data, 'id = ?', [$id]);
        } else {
            $slug = trim(post('slug'));
            if ($slug === '' || !preg_match('/^[a-z0-9\-]{2,64}$/', $slug)) {
                $slug = 'a' . time();
            }
            if (Db::value('SELECT id FROM qm_article WHERE slug = ?', [$slug])) {
                $slug .= '-' . substr((string) time(), -4);
            }
            $data['slug'] = $slug;
            $data['views'] = 0;
            $data['created_at'] = date('Y-m-d H:i:s');
            Db::insert('qm_article', $data);
        }
        // 文章列表与文章详情页都在整页缓存里，内容变了要让它立刻失效
        PageCache::flush();
        redirect('admin/articles');
    }

    /** 文章：删除（同时让整页缓存失效） */
    public function articleDelete(): void
    {
        $this->auth();
        csrf_verify();
        $id = (int) post('id', '0');
        if ($id > 0) {
            Db::run('DELETE FROM qm_article WHERE id = ?', [$id]);
            PageCache::flush();
        }
        redirect('admin/articles/');
    }

    public function keywords(): void
    {
        $this->auth();
        $rows = Db::all('SELECT keyword, COUNT(*) AS n, MAX(created_at) AS last_at FROM qm_search_log
                         GROUP BY keyword ORDER BY n DESC LIMIT 100');
        $this->render('admin/keywords', ['title' => '搜索词分析 · 后台', 'rows' => $rows]);
    }

    /** 搜索词：导出 CSV */
    public function keywordsExport(): void
    {
        $this->auth();
        $rows = Db::all('SELECT keyword, COUNT(*) AS n, MAX(created_at) AS last_at FROM qm_search_log
                         GROUP BY keyword ORDER BY n DESC LIMIT 5000');
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="keywords-' . date('Ymd-His') . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['关键词', '搜索次数', '最近搜索时间']);
        foreach ($rows as $r) {
            fputcsv($out, [$r['keyword'], $r['n'], (string) $r['last_at']]);
        }
        fclose($out);
        exit;
    }

    /** 订单：清理历史待支付订单（已支付订单一律保留） */
    public function orderCleanup(): void
    {
        $this->auth();
        csrf_verify();
        $days = (int) post('days', '7');
        $days = max(1, min(365, $days));
        $before = date('Y-m-d H:i:s', time() - $days * 86400);
        $n = (int) Db::value('SELECT COUNT(*) FROM qm_order WHERE status = 0 AND created_at < ?', [$before]);
        if ($n > 0) {
            Db::run('DELETE FROM qm_order WHERE status = 0 AND created_at < ?', [$before]);
        }
        redirect('admin/orders/?cleaned=' . $n);
    }

    // ---------------- 账号设置 ----------------

    /** 当前登录账号 */
    private function me(): array
    {
        $row = Db::one('SELECT * FROM qm_admin WHERE id = ?', [(int) ($_SESSION['admin_id'] ?? 0)]);
        if (!$row) {
            redirect('admin/login');
        }
        return $row;
    }

    /** 账号设置页：修改登录用户名与密码 */
    public function profileForm(): void
    {
        $this->auth();
        $this->render('admin/profile', [
            'title' => '账号设置 · 后台',
            'row'   => $this->me(),
            'ok'    => get_param('ok'),
            'err'   => get_param('err'),
        ]);
    }

    /**
     * 保存账号设置。
     * 改用户名与改密码都要求先验证当前密码：后台登录态可能被遗留的浏览器会话沿用，
     * 只有重新输入密码才能确认操作者本人还在场。
     */
    public function profileSave(): void
    {
        $this->auth();
        csrf_verify();
        $row = $this->me();
        $id = (int) $row['id'];

        if (!password_verify((string) ($_POST['current_password'] ?? ''), (string) $row['password_hash'])) {
            redirect('admin/profile/?err=current');
        }
        $user = post('username');
        if (!preg_match('/^[A-Za-z0-9_]{3,32}$/', $user)) {
            redirect('admin/profile/?err=user');
        }
        $dup = Db::value('SELECT id FROM qm_admin WHERE username = ? AND id <> ?', [$user, $id]);
        if ($dup) {
            redirect('admin/profile/?err=dup');
        }

        $data = ['username' => $user];
        $new = (string) ($_POST['new_password'] ?? '');
        if ($new !== '') {
            if (strlen($new) < 8) {
                redirect('admin/profile/?err=short');
            }
            if ($new !== (string) ($_POST['new_password2'] ?? '')) {
                redirect('admin/profile/?err=mismatch');
            }
            $data['password_hash'] = password_hash($new, PASSWORD_DEFAULT);
        }
        Db::update('qm_admin', $data, 'id = ?', [$id]);
        $_SESSION['admin_name'] = $user;
        if (isset($data['password_hash'])) {
            // 改了密码就换一次会话 ID，让可能存在的旧会话失效（防会话固定）
            session_regenerate_id(true);
        }
        redirect('admin/profile/?ok=1');
    }

    // ---------------- 系统与升级 ----------------

    /** 系统信息与版本更新检查 */
    public function system(): void
    {
        $this->auth();
        $upd = Updater::check();
        $result = $_SESSION['upgrade_result'] ?? null;
        unset($_SESSION['upgrade_result']);
        $pushed = $_SESSION['baidu_push_result'] ?? null;
        unset($_SESSION['baidu_push_result']);
        $this->render('admin/system', [
            'title'    => '系统与升级 · 后台',
            'upd'      => $upd,
            'env'      => $this->envInfo(),
            'checked'  => get_param('checked') === '1',
            'cap'      => Updater::capabilities(),
            'result'   => is_array($result) ? $result : null,
            'logs'     => Updater::logs(10),
            'baidu'    => [
                'ready'  => BaiduPush::ready(),
                'total'  => count(BaiduPush::urlsFromSitemap()),
                'result' => is_array($pushed) ? $pushed : null,
            ],
        ]);
    }

    /** 立即检查更新（清缓存后重查） */
    public function checkUpdate(): void
    {
        $this->auth();
        csrf_verify();
        Updater::clearCache();
        Updater::check(true);
        redirect('admin/system/?checked=1');
    }

    /** 一键自动升级：git 拉取 + 数据库迁移，失败尽量回滚 */
    public function upgrade(): void
    {
        $this->auth();
        csrf_verify();
        $force = post('force') === '1';
        $_SESSION['upgrade_result'] = Updater::upgrade($force);
        redirect('admin/system/?upgraded=1');
    }

    /** 一键把最近更新的 URL 推送到百度普通收录 */
    public function baiduPush(): void
    {
        $this->auth();
        csrf_verify();
        @set_time_limit(300);
        $limit = (int) post('limit');
        if ($limit < 1 || $limit > 2000) {
            $limit = 500;
        }
        $urls = BaiduPush::urlsFromSitemap();
        $urls = array_slice($urls, -$limit);
        $res = BaiduPush::pushAll($urls);
        $res['at'] = date('Y-m-d H:i:s');
        $res['limit'] = $limit;
        $_SESSION['baidu_push_result'] = $res;
        redirect('admin/system/?pushed=1');
    }

    /** 运行环境概览 */
    private function envInfo(): array
    {
        $driver = (string) Config::get('db.driver');
        $info = [
            ['运行环境', PHP_VERSION, PHP_SAPI === 'cli' ? 'CLI' : 'Web'],
            ['数据库', $driver === 'sqlite' ? 'SQLite' : 'MySQL', $driver === 'sqlite'
                ? (string) Config::get('db.sqlite')
                : Config::get('db.host') . ':' . Config::get('db.port') . '/' . Config::get('db.database')],
            ['站点地址', (string) app('base_url') ?: '未配置（按访问域名识别）', ''],
            ['支付通道', (string) app('pay_mode'), ''],
            ['整页缓存', Config::get('app.page_cache') ? '开启' : '关闭', Config::get('app.page_cache_ttl') . ' 秒'],
            ['时区', (string) app('timezone'), date('Y-m-d H:i:s')],
        ];
        if ($driver === 'sqlite') {
            $f = (string) Config::get('db.sqlite');
            $info[] = ['库文件', is_file($f) ? number_format(filesize($f) / 1048576, 1) . ' MB' : '不存在', $f];
        }
        return $info;
    }
}
