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
