<?php
/** 简易后台：登录、仪表盘、订单、字库、文章、搜索词 */
final class AdminController
{
    private function auth(): void
    {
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

    public function orders(): void
    {
        $this->auth();
        $page = page_no();
        $per = 20;
        $total = (int) Db::value('SELECT COUNT(*) FROM qm_order');
        $rows = Db::all(
            'SELECT * FROM qm_order ORDER BY id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per)
        );
        $this->render('admin/orders', [
            'title' => '订单管理 · 后台',
            'rows'  => $rows,
            'page'  => $page,
            'pages' => max(1, (int) ceil($total / $per)),
        ]);
    }

    public function chars(): void
    {
        $this->auth();
        $page = page_no();
        $per = 30;
        $kw = get_param('kw');
        $where = 'status = 1';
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
        ]);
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
        redirect('admin/articles');
    }

    public function keywords(): void
    {
        $this->auth();
        $rows = Db::all('SELECT keyword, COUNT(*) AS n, MAX(created_at) AS last_at FROM qm_search_log
                         GROUP BY keyword ORDER BY n DESC LIMIT 100');
        $this->render('admin/keywords', ['title' => '搜索词分析 · 后台', 'rows' => $rows]);
    }
}
