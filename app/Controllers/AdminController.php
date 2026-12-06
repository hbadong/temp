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
            'freq'           => max(0, (int) post('freq', '0')),
            'imagery'        => mb_substr(post('imagery'), 0, 200),
            'polarity'       => mb_substr(post('polarity'), 0, 16),
            'is_trendy'      => post('is_trendy') === '1' ? 1 : 0,
            'structure'      => mb_substr(post('structure'), 0, 16),
            'semantic'       => mb_substr(post('semantic'), 0, 200),
            'tone'           => mb_substr(post('tone'), 0, 16),
            'era'            => mb_substr(post('era'), 0, 32),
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
        $rows = Db::all('SELECT * FROM qm_article ORDER BY id DESC');
        $this->render('admin/articles', ['title' => '文章管理 · 后台', 'rows' => $rows]);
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
}
