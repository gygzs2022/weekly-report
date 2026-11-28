document.addEventListener('DOMContentLoaded', function () {
  var checkAll = document.getElementById('check-all');
  if (checkAll) {
    checkAll.addEventListener('change', function () {
      document.querySelectorAll('.row-check').forEach(function (cb) {
        cb.checked = checkAll.checked;
      });
    });
  }
});

function submitBulk(value) {
  var form = document.getElementById('bulk-form');
  var checked = document.querySelectorAll('.row-check:checked');
  if (!checked.length) {
    alert('请先勾选人员');
    return;
  }
  document.getElementById('bulk-value').value = value;
  form.submit();
}
/* ===== 部门树：展开收起 + 多选 + 父子联动 ===== */
(function () {
  function updateCount(tree) {
    var n = tree.querySelectorAll('input[type=checkbox]:checked').length;
    var el = tree.querySelector('.dt-count');
    if (el) { el.textContent = n; }
  }
  function initTree(tree) {
    if (tree.dataset.dtReady === '1') { return; }
    tree.dataset.dtReady = '1';
    tree.addEventListener('click', function (e) {
      var toggle = e.target.closest ? e.target.closest('.dt-toggle') : null;
      if (toggle) {
        var node = toggle.closest('.dt-node');
        var ul = node ? node.querySelector('.dt-children') : null;
        if (ul) {
          var open = ul.style.display !== 'none';
          ul.style.display = open ? 'none' : '';
          toggle.classList.toggle('open', !open);
          toggle.textContent = open ? '\u25B8' : '\u25BE';
        }
        return;
      }
      var tool = e.target.closest ? e.target.closest('[data-dt]') : null;
      if (tool) {
        var act = tool.getAttribute('data-dt');
        if (act === 'expand' || act === 'collapse') {
          var show = act === 'expand';
          tree.querySelectorAll('.dt-children').forEach(function (ul) { ul.style.display = show ? '' : 'none'; });
          tree.querySelectorAll('.dt-toggle').forEach(function (b) {
            b.classList.toggle('open', show);
            b.textContent = show ? '\u25BE' : '\u25B8';
          });
        } else if (act === 'clear') {
          tree.querySelectorAll('input[type=checkbox]').forEach(function (c) { c.checked = false; });
        }
        updateCount(tree);
      }
    });
    tree.addEventListener('change', function (e) {
      var cb = e.target;
      if (!cb || cb.type !== 'checkbox') { return; }
      var node = cb.closest('.dt-node');
      if (!node) { return; }
      node.querySelectorAll('.dt-children input[type=checkbox]').forEach(function (c) { c.checked = cb.checked; });
      if (cb.checked) {
        var p = node.parentElement ? node.parentElement.closest('.dt-node') : null;
        while (p) {
          var pc = p.querySelector('.dt-row input[type=checkbox]');
          if (pc) { pc.checked = true; }
          p = p.parentElement ? p.parentElement.closest('.dt-node') : null;
        }
      }
      updateCount(tree);
    });
    updateCount(tree);
  }
  function initAll() { document.querySelectorAll('.dept-tree').forEach(initTree); }
  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', initAll); } else { initAll(); }
  try {
    new MutationObserver(function (muts) {
      muts.forEach(function (m) {
        Array.prototype.forEach.call(m.addedNodes || [], function (n) {
          if (n.nodeType !== 1) { return; }
          if (n.classList && n.classList.contains('dept-tree')) { initTree(n); }
          else if (n.querySelectorAll) { n.querySelectorAll('.dept-tree').forEach(initTree); }
        });
      });
    }).observe(document.documentElement, { childList: true, subtree: true });
  } catch (e) {}
})();

/* ===== 移动端：侧栏抽屉 + 表格横向滚动容器 ===== */
function wrToggleNav(open) {
  var on = (typeof open === 'boolean') ? open : !document.body.classList.contains('nav-open');
  document.body.classList.toggle('nav-open', on);
  try { document.body.style.overflow = on ? 'hidden' : ''; } catch (e) {}
}
document.addEventListener('DOMContentLoaded', function () {
  // 1) 给宽表格套一层可横向滚动的容器（手机上好滑动）
  document.querySelectorAll('table.doc-table, table.table').forEach(function (t) {
    if (t.classList.contains('doc-meta')) { return; }        // 抬头表不需要滚
    if (t.closest('.table-wrap')) { return; }
    var wrap = document.createElement('div');
    wrap.className = 'table-wrap';
    t.parentNode.insertBefore(wrap, t);
    wrap.appendChild(t);
  });

  // 2) 点击侧栏菜单项后自动收起抽屉
  document.querySelectorAll('.sidebar .nav-item').forEach(function (a) {
    a.addEventListener('click', function () {
      if (window.innerWidth <= 768) { wrToggleNav(false); }
    });
  });

  // 3) Esc 关闭抽屉
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') { wrToggleNav(false); }
  });

  // 4) 屏幕变宽时自动复位
  window.addEventListener('resize', function () {
    if (window.innerWidth > 768 && document.body.classList.contains('nav-open')) {
      wrToggleNav(false);
    }
  });
});
