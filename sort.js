// Click a column heading to sort any table with class "sortable".
document.querySelectorAll('table.sortable').forEach(function (table) {
  var heads = table.querySelectorAll('thead th');
  function num(s) { var v = parseFloat(String(s).replace(/[^0-9.\-]/g, '')); return isNaN(v) ? null : v; }
  heads.forEach(function (th, idx) {
    th.addEventListener('click', function () {
      var tb = table.tBodies[0], rows = Array.prototype.slice.call(tb.rows);
      if (!rows.length) return;
      var isNum = num(rows[0].cells[idx].textContent) !== null;
      var dir = th.dataset.dir ? (th.dataset.dir === 'asc' ? 'desc' : 'asc') : (isNum ? 'desc' : 'asc');
      heads.forEach(function (x) { delete x.dataset.dir; });
      th.dataset.dir = dir;
      rows.sort(function (a, b) {
        var x = a.cells[idx].textContent.trim(), y = b.cells[idx].textContent.trim(), nx = num(x), ny = num(y), r;
        if (nx !== null && ny !== null) r = nx - ny;
        else if (nx !== null) return -1;      // numbers stay above dashes
        else if (ny !== null) return 1;
        else r = x.localeCompare(y);
        return dir === 'asc' ? r : -r;
      });
      rows.forEach(function (r) { tb.appendChild(r); });
    });
  });
});

// Search box: filters the table on the page as you type. Any word order works, accents are ignored
// (José = jose), and number-only columns are skipped so only names and team abbreviations are matched.
document.querySelectorAll('input.table-search').forEach(function (box) {
  var main = box.closest('main') || document;
  var body = main.querySelector('table tbody');
  if (!body) return;
  var none = main.querySelector('.no-match');
  if (!none) {
    none = document.createElement('p');
    none.className = 'hint no-match'; none.hidden = true; none.textContent = 'No matches.';
    var wrap = body.closest('.table-wrap');
    if (wrap) wrap.parentNode.insertBefore(none, wrap.nextSibling);
  }
  function norm(s) { return String(s).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase(); }
  var rows = Array.prototype.slice.call(body.rows).map(function (tr) {
    var text = Array.prototype.filter.call(tr.cells, function (c) { return !/^[\d.\-+\s]*$/.test(c.textContent); })
      .map(function (c) { return c.textContent; }).join(' ');
    return { tr: tr, text: norm(text) };
  });
  box.addEventListener('input', function () {
    var words = norm(box.value).split(/\s+/).filter(Boolean), shown = 0;
    rows.forEach(function (r) {
      var ok = words.every(function (w) { return r.text.indexOf(w) > -1; });
      r.tr.style.display = ok ? '' : 'none';
      if (ok) shown++;
    });
    if (none) none.hidden = shown > 0;
  });
});
