// Role catalogue picker: one checkbox per group ticks or clears the whole group and follows its members.
(function () {
  document.querySelectorAll('.rc-group').forEach(function (g) {
    var all = g.querySelector('[data-all]'), items = g.querySelectorAll('input[name="products[]"]');
    function sync() { var n = 0; items.forEach(function (c) { if (c.checked) n++; }); all.checked = n === items.length; all.indeterminate = n > 0 && n < items.length; }
    all.addEventListener('change', function () { items.forEach(function (c) { c.checked = all.checked; }); sync(); });
    items.forEach(function (c) { c.addEventListener('change', sync); });
    sync();
  });
})();
