function addRow(key, prefillValue) {
  var tpl = document.getElementById('tpl-' + key);
  var tbody = document.getElementById('tbody-' + key);
  if (!tpl || !tbody) { return; }
  var k = 'r' + Math.random().toString(36).slice(2, 9);
  var holder = document.createElement('tbody');
  holder.innerHTML = tpl.innerHTML.split('__K__').join(k);
  var row = holder.firstElementChild;
  if (!row) { return; }
  tbody.appendChild(row);
  renumber(key);
  if (prefillValue !== undefined && prefillValue !== null && prefillValue !== '') {
    var first = row.querySelector('input:not([type=file]), textarea');
    if (first) { first.value = prefillValue; }
  }
}

function addRowValues(key, values) {
  addRow(key);
  var tbody = document.getElementById('tbody-' + key);
  var row = tbody ? tbody.lastElementChild : null;
  if (!row) { return; }
  Object.keys(values).forEach(function (k) {
    var el = row.querySelector('[name$="[' + k + ']"]');
    if (el) { el.value = values[k]; }
  });
  var focusEl = row.querySelector('textarea, input:not([type=file])');
  if (focusEl) { focusEl.focus(); }
}

function removeRow(btn) {
  var tr = btn.closest('tr');
  if (!tr) { return; }
  var tbody = tr.parentNode;
  tbody.removeChild(tr);
  if (tbody.id && tbody.id.indexOf('tbody-') === 0) { renumber(tbody.id.slice(6)); }
}

function renumber(key) {
  var tbody = document.getElementById('tbody-' + key);
  if (!tbody) { return; }
  Array.prototype.forEach.call(tbody.children, function (tr, i) {
    var cell = tr.querySelector('.doc-idx');
    if (cell) { cell.textContent = i + 1; }
  });
}
function addRowWithCategory(blockKey, catField, selId) {
  var sel = document.getElementById(selId);
  var v = sel ? sel.value : '';
  if (!v) { alert('请先选择工作大项'); return; }
  var vals = {};
  vals[catField] = v;
  addRowValues(blockKey, vals);
}

/* ===== 汇总台：手动排序 ===== */
// 上移 / 下移一行（只是调换 DOM 顺序，保存时按顺序写 sort_no）
function wrMoveRow(btn, dir) {
  var tr = btn.closest('tr');
  if (!tr) { return; }
  var tbody = tr.parentNode;
  if (dir < 0) {
    var prev = tr.previousElementSibling;
    if (prev) { tbody.insertBefore(tr, prev); }
  } else {
    var next = tr.nextElementSibling;
    if (next) { tbody.insertBefore(next, tr); }
  }
  if (tbody.id && tbody.id.indexOf('tbody-') === 0) { renumber(tbody.id.slice(6)); }
}

// 取一行的工作大项值（该行第一个 select 就是大项列）
function wrRowCat(tr) {
  var sel = tr.querySelector('select');
  return sel ? (sel.value || '') : '';
}

// 按工作大项排序：相同的保持原来的先后顺序；没有大项的排到最后
function wrSortBlock(key) {
  var tbody = document.getElementById('tbody-' + key);
  if (!tbody) { return; }
  var rows = Array.prototype.slice.call(tbody.children);
  rows.sort(function (a, b) {
    var ca = wrRowCat(a);
    var cb = wrRowCat(b);
    if (ca === cb) { return 0; }
    if (ca === '') { return 1; }
    if (cb === '') { return -1; }
    return ca.localeCompare(cb, 'zh-Hans-CN');
  });
  rows.forEach(function (tr) { tbody.appendChild(tr); });
  renumber(key);
}

// 排序全部块（纳入完成后自动调用）
function wrSortAllBlocks() {
  var bodies = document.querySelectorAll('tbody[id^="tbody-"]');
  for (var i = 0; i < bodies.length; i++) {
    wrSortBlock(bodies[i].id.slice(6));
  }
}
