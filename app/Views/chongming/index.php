<?php include __DIR__ . '/../partials/breadcrumb.php'; ?>
<div class="card">
  <h1>重名查询</h1>
  <p class="muted">输入姓氏与名字，按站内字库的字频权重估算这个名字的常见程度。<b>结果为估算区间，不是权威统计数据</b>——本站不接入任何外部人口数据源，估算口径完全公开可复核。</p>
  <form class="qform" id="cm-form" style="margin-top:16px">
    <?= csrf_field() ?>
    <div class="form-row">
      <label for="cm-surname">姓氏</label>
      <input id="cm-surname" name="surname" maxlength="2" placeholder="如：李" required>
    </div>
    <div class="form-row">
      <label for="cm-given">名字</label>
      <input id="cm-given" name="given_name" maxlength="2" placeholder="如：子墨" required>
    </div>
    <button class="qbtn" type="submit">查询重名情况</button>
  </form>
  <div id="cm-result" style="margin-top:18px"></div>
</div>

<div class="card">
  <h2>高频撞名用字（网红字）</h2>
  <p class="muted">这些字在近年的新生儿名字中出现频率偏高，起名时留意可以降低撞名概率。生成名字时勾选「避开网红字」即可自动排除。</p>
  <div class="chips" style="margin-top:10px">
    <?php foreach ($trendy as $t): ?>
      <span class="tag" title="<?= e($t['meaning']) ?>"><?= e($t['char']) ?> <span class="muted"><?= e($t['pinyin']) ?></span></span>
    <?php endforeach; ?>
  </div>
</div>

<?php if ($hot): ?>
<div class="card">
  <h2>站内高分名字参考</h2>
  <div class="hotname-list">
    <?php foreach ($hot as $h): ?>
      <span class="hotname"><?= e($h['name']) ?> <span class="muted"><?= (int) $h['score'] ?></span></span>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<script>
(function () {
  var form = document.getElementById('cm-form');
  var box  = document.getElementById('cm-result');
  if (!form) return;
  form.addEventListener('submit', function (ev) {
    ev.preventDefault();
    box.innerHTML = '<p class="muted">计算中…</p>';
    var fd = new URLSearchParams(new FormData(form)).toString();
    fetch('<?= e(url('api/chongming')) ?>', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
      body: fd
    }).then(function (r) { return r.json(); }).then(function (res) {
      if (!res || res.code !== 200) {
        box.innerHTML = '<div class="alert alert-error">' + ((res && res.msg) || '查询失败') + '</div>';
        return;
      }
      var d = res;
      var html = '<div class="name-card"><h3>' + d.surname + d.given_name + '</h3>'
        + '<p>' + d.text + '</p>'
        + '<div class="bar-row"><span class="bar-name">常见度</span>'
        + '<span class="bar-track"><i class="bar-fill" style="width:' + d.index + '%"></i></span>'
        + '<span class="bar-val">' + d.index + '</span></div>';
      html += '</div>';
      box.innerHTML = html;
    }).catch(function () {
      box.innerHTML = '<div class="alert alert-error">网络异常，请稍后重试</div>';
    });
  });
})();
</script>
