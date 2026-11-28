/*!
 * 可搜索下拉框：所有 <select> 支持「输入即搜 + 模糊 + 拼音」
 * 拼音数据来自 pinyin-map.js（window.DSH_PINYIN）
 * 不依赖任何第三方库；原生 select 仍在表单里，提交逻辑不变
 */
(function () {
  var PY = window.DSH_PINYIN || {};

  function pinyinOf(text) {
    var full = '';
    var init = '';
    for (var i = 0; i < text.length; i++) {
      var ch = text.charAt(i);
      if (/[a-zA-Z0-9]/.test(ch)) {
        full += ch.toLowerCase();
        init += ch.toLowerCase();
        continue;
      }
      var py = PY[ch];
      if (py) {
        full += py;
        init += py.charAt(0);
      }
    }
    return { full: full, init: init };
  }

  function isSubsequence(hay, needle) {
    if (!needle) { return true; }
    var i = 0;
    for (var j = 0; j < hay.length && i < needle.length; j++) {
      if (hay.charAt(j) === needle.charAt(i)) { i++; }
    }
    return i === needle.length;
  }

  function matchScore(text, query) {
    var t = String(text).trim();
    if (!t) { return -1; }
    var q = query.toLowerCase();
    var tl = t.toLowerCase();
    if (tl.indexOf(q) === 0) { return 1000; }
    if (tl.indexOf(q) > 0) { return 900 - tl.indexOf(q); }
    var py = pinyinOf(t);
    if (py.full.indexOf(q) === 0) { return 850; }
    if (py.full.indexOf(q) > 0) { return 800 - py.full.indexOf(q); }
    if (py.init.indexOf(q) === 0) { return 700; }
    if (py.init.indexOf(q) > 0) { return 650 - py.init.indexOf(q); }
    if (q.length >= 2 && isSubsequence(py.full, q)) { return 400; }
    if (q.length >= 2 && isSubsequence(py.init, q)) { return 350; }
    if (q.length >= 2 && isSubsequence(tl, q)) { return 300; }
    return -1;
  }

  function enhance(select) {
    if (select.dataset.ssReady === '1' || select.disabled) { return; }
    if (select.getAttribute('data-no-search') !== null) { return; }
    if (select.multiple) { enhanceMultiple(select); return; }
    select.dataset.ssReady = '1';

    var wrap = document.createElement('span');
    wrap.className = 'ss-wrap';
    select.parentNode.insertBefore(wrap, select);
    wrap.appendChild(select);
    select.classList.add('ss-native');

    var input = document.createElement('input');
    input.type = 'text';
    input.className = 'input ss-input';
    input.autocomplete = 'off';
    input.placeholder = select.getAttribute('data-placeholder') || '点这里选择，可直接输入 / 拼音搜索';
    wrap.appendChild(input);

    var list = document.createElement('div');
    list.className = 'ss-list';
    wrap.appendChild(list);

    function options() {
      return Array.prototype.slice.call(select.options).filter(function (o) { return !o.disabled; });
    }
    function syncText() {
      var opt = select.options[select.selectedIndex];
      input.value = opt ? opt.text.trim() : '';
    }
    function close() { wrap.classList.remove('ss-open'); }
    function open() {
      wrap.classList.add('ss-open');
      render(input.value === currentText() ? '' : input.value);
    }
    function currentText() {
      var opt = select.options[select.selectedIndex];
      return opt ? opt.text.trim() : '';
    }
    function choose(opt) {
      select.value = opt.value;
      syncText();
      close();
      select.dispatchEvent(new Event('change', { bubbles: true }));
    }
    function render(query) {
      var q = (query || '').trim();
      var items = options().map(function (o) {
        return { opt: o, score: q === '' ? 1 : matchScore(o.text, q) };
      }).filter(function (x) { return x.score >= 0; });
      if (q !== '') {
        items.sort(function (a, b) { return b.score - a.score; });
      }
      items = items.slice(0, 80);
      list.innerHTML = '';
      if (!items.length) {
        var empty = document.createElement('div');
        empty.className = 'ss-empty';
        empty.textContent = '没有匹配的选项';
        list.appendChild(empty);
        return;
      }
      items.forEach(function (x, idx) {
        var row = document.createElement('div');
        row.className = 'ss-opt' + (x.opt.selected ? ' ss-current' : '') + (idx === 0 ? ' ss-active' : '');
        row.textContent = x.opt.text.trim();
        row.addEventListener('mousedown', function (e) { e.preventDefault(); choose(x.opt); });
        list.appendChild(row);
      });
    }
    function move(dir) {
      var rows = list.querySelectorAll('.ss-opt');
      if (!rows.length) { return; }
      var cur = list.querySelector('.ss-opt.ss-active');
      var idx = Array.prototype.indexOf.call(rows, cur);
      idx = idx < 0 ? 0 : Math.min(rows.length - 1, Math.max(0, idx + dir));
      rows.forEach(function (r) { r.classList.remove('ss-active'); });
      rows[idx].classList.add('ss-active');
      rows[idx].scrollIntoView({ block: 'nearest' });
    }

    input.addEventListener('focus', open);
    input.addEventListener('click', function () { open(); });
    input.addEventListener('input', function () { wrap.classList.add('ss-open'); render(input.value); });
    input.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowDown') { e.preventDefault(); move(1); }
      else if (e.key === 'ArrowUp') { e.preventDefault(); move(-1); }
      else if (e.key === 'Enter') {
        var active = list.querySelector('.ss-opt.ss-active');
        if (active) { e.preventDefault(); choose(options().filter(function (o) { return o.text.trim() === active.textContent; })[0] || select.options[select.selectedIndex]); }
      } else if (e.key === 'Escape') { close(); syncText(); }
    });
    input.addEventListener('blur', function () {
      setTimeout(function () { close(); syncText(); }, 150);
    });
    select.addEventListener('change', syncText);
    syncText();
  }

  /** 多选下拉：加一个搜索框，过滤可见选项 */
  function enhanceMultiple(select) {
    if (select.dataset.ssReady === '1') { return; }
    select.dataset.ssReady = '1';
    var box = document.createElement('input');
    box.type = 'text';
    box.className = 'input ss-filter';
    box.placeholder = '输入姓名 / 拼音筛选下面的名单';
    box.autocomplete = 'off';
    select.parentNode.insertBefore(box, select);
    box.addEventListener('input', function () {
      var q = box.value.trim();
      Array.prototype.forEach.call(select.options, function (o) {
        if (!q) { o.hidden = false; return; }
        var py = pinyinOf(o.text);
        var hit = matchScore(o.text, q) >= 0 || (q.length >= 2 && (py.full.indexOf(q.toLowerCase()) >= 0 || py.init.indexOf(q.toLowerCase()) >= 0 || isSubsequence(py.init, q.toLowerCase())));
        o.hidden = !hit;
        o.style.display = hit ? '' : 'none';
      });
    });
  }

  function enhanceAll(root) {
    (root || document).querySelectorAll('select').forEach(enhance);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { enhanceAll(document); });
  } else {
    enhanceAll(document);
  }

  // 动态插入的下拉（表单设计器、增行等）也能自动生效
  try {
    var mo = new MutationObserver(function (muts) {
      muts.forEach(function (m) {
        Array.prototype.forEach.call(m.addedNodes || [], function (n) {
          if (n.nodeType !== 1) { return; }
          if (n.tagName === 'SELECT') { enhance(n); }
          else if (n.querySelectorAll) { enhanceAll(n); }
        });
      });
    });
    mo.observe(document.documentElement, { childList: true, subtree: true });
  } catch (e) {}
})();
