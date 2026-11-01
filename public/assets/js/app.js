/* 起名提交 + 支付轮询。原生 JS，无第三方依赖。 */
(function () {
  'use strict';

  function post(url, data) {
    return fetch(url, {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
      body: new URLSearchParams(data).toString()
    }).then(function (r) { return r.json(); });
  }

  /* ---------- 移动端导航抽屉 ---------- */
  var toggle = document.getElementById('nav-toggle');
  var nav = document.getElementById('site-nav');
  var scrim = document.getElementById('nav-scrim');

  function closeNav() {
    if (!nav) return;
    nav.classList.remove('on');
    if (scrim) { scrim.classList.remove('on'); scrim.hidden = true; }
    if (toggle) { toggle.setAttribute('aria-expanded', 'false'); toggle.setAttribute('aria-label', '打开导航菜单'); }
    document.body.style.overflow = '';
  }
  function openNav() {
    if (!nav) return;
    nav.classList.add('on');
    if (scrim) { scrim.hidden = false; requestAnimationFrame(function () { scrim.classList.add('on'); }); }
    if (toggle) { toggle.setAttribute('aria-expanded', 'true'); toggle.setAttribute('aria-label', '关闭导航菜单'); }
    document.body.style.overflow = 'hidden';
  }
  if (toggle && nav) {
    toggle.addEventListener('click', function () {
      nav.classList.contains('on') ? closeNav() : openNav();
    });
    if (scrim) { scrim.addEventListener('click', closeNav); }
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { closeNav(); } });
    // 回到桌面宽度时收起抽屉，避免状态残留
    var mq = window.matchMedia('(min-width: 861px)');
    (mq.addEventListener ? mq.addEventListener.bind(mq, 'change') : mq.addListener.bind(mq))(function (e) {
      if (e.matches) { closeNav(); }
    });
    // 抽屉内点击链接后关闭
    Array.prototype.forEach.call(nav.querySelectorAll('a'), function (a) {
      a.addEventListener('click', function () { setTimeout(closeNav, 60); });
    });
  }

  /* ---------- 首屏场景切换（宝宝/八字/周易/姓名测试） ---------- */
  var sceneTabs = document.querySelectorAll('.scene-tab');
  var sceneInput = document.getElementById('hf-scene');
  var sceneBtn = document.getElementById('hf-submit');
  var LABELS = {
    bbqm: '立即起名', bzqm: '立即起名',
    zyqm: '立即起名', xmpd: '立即测试'
  };
  function applyScene(key) {
    if (sceneInput) { sceneInput.value = key; }
    if (sceneBtn) { sceneBtn.textContent = LABELS[key] || '立即起名'; }
    var isTest = key === 'xmpd';
    Array.prototype.forEach.call(document.querySelectorAll('.hf-only-test'), function (pane) {
      pane.hidden = !isTest;
      Array.prototype.forEach.call(pane.querySelectorAll('input,select'), function (el) {
        el.required = isTest;
      });
    });
  }
  if (sceneTabs.length) {
    Array.prototype.forEach.call(sceneTabs, function (tab) {
      tab.addEventListener('click', function () {
        var key = tab.getAttribute('data-scene');
        Array.prototype.forEach.call(sceneTabs, function (t) {
          var on = t === tab;
          t.classList.toggle('active', on);
          t.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        applyScene(key);
      });
    });
    applyScene(sceneInput ? sceneInput.value : 'bbqm');
  }

  /* ---------- 出生日期：年 / 月 / 日 三段合成 birth_date ---------- */
  var dateSyncers = [];
  Array.prototype.forEach.call(document.querySelectorAll('[data-birth-date]'), function (box) {
    var y = box.querySelector('select[data-role=year]');
    var m = box.querySelector('select[data-role=month]');
    var d = box.querySelector('select[data-role=day]');
    var hid = document.getElementById(box.getAttribute('data-target'));
    if (!y || !m || !d || !hid) return;

    function pad(n) { return n < 10 ? '0' + n : '' + n; }

    /* 按年月生成当月天数，避免 2 月 30 日这类无效日期 */
    function fillDays() {
      var yy = parseInt(y.value, 10), mm = parseInt(m.value, 10);
      var max = (yy && mm) ? new Date(yy, mm, 0).getDate() : 31;
      var cur = parseInt(d.value, 10) || 0;
      var html = '<option value="">日</option>';
      for (var i = 1; i <= max; i++) { html += '<option value="' + i + '">' + i + ' 日</option>'; }
      d.innerHTML = html;
      if (cur && cur <= max) { d.value = String(cur); }
    }
    function sync() {
      hid.value = (y.value && m.value && d.value)
        ? y.value + '-' + pad(parseInt(m.value, 10)) + '-' + pad(parseInt(d.value, 10))
        : '';
    }
    fillDays();
    sync();
    y.addEventListener('change', function () { fillDays(); sync(); });
    m.addEventListener('change', function () { fillDays(); sync(); });
    d.addEventListener('change', sync);
    dateSyncers.push(sync);
  });
  function syncBirthDate() {
    for (var i = 0; i < dateSyncers.length; i++) { dateSyncers[i](); }
  }

  /* ---------- 起名表单 ---------- */
  var form = document.getElementById('qiming-form');
  if (form) {
    form.addEventListener('submit', function (ev) {
      ev.preventDefault();
      syncBirthDate();
      var btn = form.querySelector('button[type=submit]');
      var tip = document.getElementById('form-tip');
      var fd = new FormData(form);
      var data = {};
      fd.forEach(function (v, k) { data[k] = v; });
      var idleLabel = btn ? btn.textContent : '';
      if (btn) { btn.disabled = true; btn.textContent = '正在排盘计算…'; }
      if (tip) { tip.textContent = ''; }
      post(form.getAttribute('action'), data).then(function (res) {
        if (res.code === 200 && res.redirect) {
          window.location.href = res.redirect;
          return;
        }
        if (tip) { tip.textContent = res.msg || '提交失败，请重试'; }
        if (btn) { btn.disabled = false; btn.textContent = idleLabel; }
      }).catch(function () {
        if (tip) { tip.textContent = '网络异常，请稍后重试'; }
        if (btn) { btn.disabled = false; btn.textContent = idleLabel; }
      });
    });
  }

  /* ---------- 付费方案分批展开 ---------- */
  var more = document.getElementById('paid-more');
  if (more) {
    more.addEventListener('click', function () {
      var items = document.querySelectorAll('#paid-list .paid-item');
      var step = parseInt(more.getAttribute('data-step'), 10) || 24;
      var shown = 0;
      for (var i = 0; i < items.length && shown < step; i++) {
        if (items[i].style.display === 'none') {
          items[i].style.display = '';
          shown++;
        }
      }
      var left = 0;
      for (var j = 0; j < items.length; j++) {
        if (items[j].style.display === 'none') { left++; }
      }
      if (left > 0) {
        more.textContent = '显示更多方案（还有 ' + left + ' 组）';
      } else {
        more.textContent = '已显示全部方案';
        more.disabled = true;
      }
    });
  }

  /* ---------- 支付 ---------- */
  var payBox = document.getElementById('pay-box');
  if (payBox) {
    var orderNo = payBox.getAttribute('data-order');
    var qrArea = document.getElementById('qr-area');
    var statusTip = document.getElementById('pay-status');
    var pollTimer = null;

    function loadChannel(channel) {
      qrArea.innerHTML = '<p class="muted">正在获取支付信息…</p>';
      post(payBox.getAttribute('data-api'), { order_no: orderNo, channel: channel })
        .then(function (res) {
          if (res.code !== 200) {
            qrArea.innerHTML = '<p class="muted">' + (res.msg || '获取失败') + '</p>';
            return;
          }
          qrArea.innerHTML = '<div class="qr-box"><p style="margin:0 0 8px">'
            + (channel === 'alipay' ? '支付宝' : '微信') + '支付 · ¥' + res.amount + '</p>'
            + '<a class="btn" href="' + res.pay_url + '" target="_blank" rel="noopener">打开支付页</a>'
            + '<p class="muted" style="font-size:12px;margin:10px 0 0">'
            + '接入真实网关后，此处应展示网关返回的二维码图片。</p></div>';
        });
    }

    Array.prototype.forEach.call(document.querySelectorAll('.pay-methods button'), function (b) {
      b.addEventListener('click', function () {
        Array.prototype.forEach.call(document.querySelectorAll('.pay-methods button'), function (x) {
          x.classList.remove('active');
        });
        b.classList.add('active');
        loadChannel(b.getAttribute('data-channel'));
      });
    });
    var first = document.querySelector('.pay-methods button');
    if (first) { loadChannel(first.getAttribute('data-channel')); }

    function poll() {
      fetch(payBox.getAttribute('data-status'))
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (res.code === 1) {
            clearInterval(pollTimer);
            if (statusTip) { statusTip.textContent = '支付成功，正在跳转…'; }
            window.location.href = res.url;
          }
        });
    }
    pollTimer = setInterval(poll, 5000);
  }
})();
