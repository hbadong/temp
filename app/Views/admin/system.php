<h1>系统与升级</h1>
<p class="muted">查看当前版本，并与代码仓库的最新提交比对，确认是否需要更新站点。</p>

<?php if ($checked): ?><div class="alert alert-ok">已重新检查。</div><?php endif; ?>

<div class="grid grid-2">
  <div class="card">
    <div class="card-head">
      <h3>版本信息</h3>
      <span class="badge badge-ok">当前 v<?= e((string) $upd['local']['version']) ?></span>
    </div>
    <div class="card-body">
      <table class="data">
        <tr><th>版本号</th><td><b><?= e((string) $upd['local']['version']) ?></b></td></tr>
        <tr><th>本地提交</th><td><code><?= e((string) ($upd['local']['commit'] ?: '未记录')) ?></code></td></tr>
        <tr><th>发布日期</th><td><?= e((string) ($upd['local']['date'] ?: '—')) ?></td></tr>
        <tr><th>发布通道</th><td><?= e((string) ($upd['local']['channel'] ?: '—')) ?></td></tr>
        <tr><th>代码仓库</th><td><code><?= e((string) ($upd['repo'] ?? '')) ?></code> / <code><?= e((string) ($upd['branch'] ?? '')) ?></code></td></tr>
      </table>
      <p class="muted">版本信息来自项目根的 <code>version.json</code>，随代码仓库一起分发。</p>
    </div>
  </div>

  <div class="card">
    <div class="card-head">
      <h3>更新检查</h3>
      <?php if (!$upd['ok']): ?>
        <span class="badge badge-wait">未完成</span>
      <?php elseif ($upd['has_update']): ?>
        <span class="badge badge-bad">有新版本</span>
      <?php else: ?>
        <span class="badge badge-ok">已是最新</span>
      <?php endif; ?>
    </div>
    <div class="card-body">
      <?php if (!$upd['ok']): ?>
        <p><?= e((string) $upd['reason']) ?></p>
      <?php elseif ($upd['has_update']): ?>
        <p>远端有比本地更新的提交：</p>
        <table class="data">
          <tr><th>最新提交</th><td><code><?= e((string) $upd['remote']['short']) ?></code></td></tr>
          <tr><th>提交说明</th><td><?= e((string) $upd['remote']['title']) ?></td></tr>
          <tr><th>提交者</th><td><?= e((string) $upd['remote']['author']) ?></td></tr>
          <tr><th>提交时间</th><td><?= e((string) $upd['remote']['date']) ?></td></tr>
          <?php if (!empty($upd['remote']['url'])): ?>
            <tr><th>查看</th><td><a href="<?= e((string) $upd['remote']['url']) ?>" target="_blank" rel="noopener">在 GitHub 上打开 ↗</a></td></tr>
          <?php endif; ?>
        </table>
      <?php else: ?>
        <p>本地提交与远端最新提交一致，无需更新。</p>
        <table class="data">
          <tr><th>远端最新</th><td><code><?= e((string) $upd['remote']['short']) ?></code></td></tr>
          <tr><th>提交说明</th><td><?= e((string) $upd['remote']['title']) ?></td></tr>
          <tr><th>提交时间</th><td><?= e((string) $upd['remote']['date']) ?></td></tr>
        </table>
      <?php endif; ?>
      <p class="muted">
        检查时间：<?= e(date('Y-m-d H:i:s', (int) $upd['checked_at'])) ?><?= $upd['cached'] ? '（读取缓存，6 小时内不重复请求）' : '' ?>
      </p>
      <form method="post" action="<?= e(url('admin/system/check')) ?>">
        <?= csrf_field() ?>
        <div class="form-actions"><button class="btn btn-ghost" type="submit">立即检查</button></div>
      </form>
    </div>
  </div>
</div>

<div class="card">
  <div class="card-head">
    <h3>自动升级</h3>
    <?php if ($cap['ok']): ?>
      <span class="badge badge-ok">可自动升级</span>
    <?php else: ?>
      <span class="badge badge-wait">仅支持手动升级</span>
    <?php endif; ?>
  </div>
  <div class="card-body">
    <?php if ($result): ?>
      <div class="alert <?= $result['ok'] ? 'alert-ok' : 'alert-warn' ?>">
        <b><?= $result['ok'] ? '升级成功' : '升级未完成' ?></b>：<?= e((string) $result['reason']) ?>
        <?php if (!empty($result['from']) || !empty($result['to'])): ?>
          <br><span class="muted"><?= e((string) $result['from']) ?> → <?= e((string) $result['to']) ?> · <?= e((string) $result['at']) ?></span>
        <?php endif; ?>
      </div>
      <?php if (!empty($result['steps'])): ?>
        <div class="table-wrap">
          <table class="data">
            <tr><th>步骤</th><th>结果</th><th>说明</th></tr>
            <?php foreach ($result['steps'] as $s): ?>
              <tr>
                <td><?= e((string) $s['name']) ?></td>
                <td><?= $s['ok'] ? '<span class="badge badge-ok">通过</span>' : '<span class="badge badge-bad">失败</span>' ?></td>
                <td class="muted"><?= e((string) $s['detail']) ?></td>
              </tr>
            <?php endforeach; ?>
          </table>
        </div>
      <?php endif; ?>
    <?php endif; ?>

    <div class="table-wrap">
      <table class="data">
        <tr><th>前置条件</th><th>状态</th><th>说明</th></tr>
        <?php foreach ($cap['items'] as $it): ?>
          <tr>
            <td><?= e((string) $it['label']) ?></td>
            <td><?= $it['ok'] ? '<span class="badge badge-ok">满足</span>' : '<span class="badge badge-bad">不满足</span>' ?></td>
            <td class="muted"><?= e((string) $it['note']) ?></td>
          </tr>
        <?php endforeach; ?>
      </table>
    </div>

    <?php if ($cap['ok']): ?>
      <form method="post" action="<?= e(url('admin/system/upgrade')) ?>"
            onsubmit="return confirm('确认立即升级？会拉取远端最新代码并执行数据库迁移，建议先备份数据库。')">
        <?= csrf_field() ?>
        <p class="muted">
          升级流程：检查本地改动 → 备份 <code>.env</code> → <code>git fetch</code> → 更新代码 →
          <code>php bin/install.php</code> 迁移表结构。代码更新失败会自动回滚到当前提交；
          已执行的数据库迁移不会回滚。
        </p>
        <p><label class="muted"><input type="checkbox" name="force" value="1">
          强制覆盖本地未提交改动（<b>会丢弃</b>工作区改动，仅在确认可丢弃时勾选）</label></p>
        <div class="form-actions"><button class="btn" type="submit">立即升级</button></div>
      </form>
    <?php else: ?>
      <p class="muted">当前环境不满足自动升级条件，请按下方「手动升级」在服务器上执行命令。</p>
    <?php endif; ?>
  </div>
</div>

<?php if ($logs): ?>
<div class="card">
  <div class="card-head"><h3>升级记录</h3></div>
  <div class="card-body">
    <div class="table-wrap">
      <table class="data">
        <tr><th>时间</th><th>结果</th><th>版本变化</th><th>说明</th></tr>
        <?php foreach ($logs as $lg): ?>
          <tr>
            <td class="muted"><?= e((string) ($lg['at'] ?? '')) ?></td>
            <td><?= !empty($lg['ok']) ? '<span class="badge badge-ok">成功</span>' : '<span class="badge badge-bad">失败</span>' ?></td>
            <td class="muted"><?= e((string) ($lg['from'] ?? '')) ?><?= !empty($lg['to']) ? ' → ' . e((string) $lg['to']) : '' ?></td>
            <td class="muted"><?= e((string) ($lg['reason'] ?? '')) ?></td>
          </tr>
        <?php endforeach; ?>
      </table>
    </div>
  </div>
</div>
<?php endif; ?>

<?php if ($upd['ok'] && $upd['has_update']): ?>
<div class="card">
  <div class="card-head"><h3>手动升级</h3></div>
  <div class="card-body">
    <p>站点文件更新后，本地版本记录也要同步，否则后台会一直提示有新版本。在服务器上执行：</p>
    <pre class="code-block">cd /path/to/项目目录
git pull origin <?= e((string) ($upd['branch'] ?? '')) ?>
php bin/install.php          # 建表/补列/补索引，不覆盖已有内容
php bin/build_data.php       # 重建数据缓存与 SEO 页面</pre>
    <p class="muted">
      没有使用 Git 部署时，可以从仓库下载最新代码覆盖站点文件，再执行上面两条 <code>php bin/</code> 命令。
      升级前请先备份数据库与 <code>.env</code>。
    </p>
  </div>
</div>
<?php endif; ?>

<div class="card">
  <div class="card-head">
    <h3>百度收录推送</h3>
    <?php if ($baidu['ready']['ok']): ?>
      <span class="badge badge-ok">可推送</span>
    <?php else: ?>
      <span class="badge badge-wait">未配置</span>
    <?php endif; ?>
  </div>
  <div class="card-body">
    <?php if ($baidu['result']): ?>
      <div class="alert <?= $baidu['result']['ok'] ? 'alert-ok' : 'alert-warn' ?>">
        <b><?= $baidu['result']['ok'] ? '推送完成' : '推送未成功' ?></b>：
        提交 <?= (int) $baidu['result']['sent'] ?> 条，成功 <?= (int) $baidu['result']['success'] ?> 条<?php if ($baidu['result']['remain'] !== null): ?>，剩余配额 <?= (int) $baidu['result']['remain'] ?><?php endif; ?>
        <br><span class="muted"><?= e((string) $baidu['result']['at']) ?></span>
        <?php foreach ($baidu['result']['errors'] as $err): ?>
          <br><span class="muted"><?= e((string) $err) ?></span>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <div class="table-wrap">
      <table class="data">
        <tr><th>条件</th><th>状态</th><th>说明</th></tr>
        <?php foreach ($baidu['ready']['items'] as $it): ?>
          <tr>
            <td><?= e((string) $it['label']) ?></td>
            <td><?= $it['ok'] ? '<span class="badge badge-ok">满足</span>' : '<span class="badge badge-bad">不满足</span>' ?></td>
            <td class="muted"><?= e((string) $it['note']) ?></td>
          </tr>
        <?php endforeach; ?>
        <tr><td>sitemap 可推 URL</td><td><?= (int) $baidu['total'] ?> 条</td><td class="muted">来自 public/sitemap.xml</td></tr>
      </table>
    </div>

    <?php if ($baidu['ready']['ok']): ?>
      <form method="post" action="<?= e(url('admin/system/baidu-push')) ?>">
        <?= csrf_field() ?>
        <p class="muted">
          主动推送能把新页面直接送进百度抓取队列，比等自然抓取快得多。单次上限 1000 条，
          配额用尽后接口会返回 0 并停止。全量推送用命令行 <code>php bin/baidu_push.php</code>。
        </p>
        <p class="muted">推送范围：
          <select name="limit">
            <option value="200">最近 200 条</option>
            <option value="500" selected>最近 500 条</option>
            <option value="1000">最近 1000 条</option>
          </select>
        </p>
        <div class="form-actions"><button class="btn" type="submit">立即推送</button></div>
      </form>
    <?php else: ?>
      <p class="muted">
        需要先在百度搜索资源平台完成站点验证，再把 token 与站点地址写进 <code>.env</code>：
        <code>QM_BAIDU_TOKEN=...</code>、<code>QM_BASE_URL=https://你的域名</code>。
      </p>
    <?php endif; ?>
  </div>
</div>

<div class="card">
  <div class="card-head"><h3>运行环境</h3></div>
  <div class="card-body">
    <div class="table-wrap">
      <table class="data">
        <tr><th>项目</th><th>值</th><th>备注</th></tr>
        <?php foreach ($env as [$k, $v, $note]): ?>
          <tr><td><?= e((string) $k) ?></td><td><?= e((string) $v) ?></td><td class="muted"><?= e((string) $note) ?></td></tr>
        <?php endforeach; ?>
      </table>
    </div>
  </div>
</div>
