// "Connect products" page: select all / count of ticked products.
(function () {
  var form = document.querySelector('.bulk-link'); if (!form) return;
  var all = form.querySelector('[data-all]'), count = form.querySelector('[data-count]');
  var items = function () { return form.querySelectorAll('input[name="products[]"]'); };
  function sync() { var n = 0; items().forEach(function (c) { if (c.checked) n++; }); count.textContent = '(' + n + ')'; all.checked = n > 0 && n === items().length; all.indeterminate = n > 0 && n < items().length; }
  all.addEventListener('change', function () { items().forEach(function (c) { c.checked = all.checked; }); sync(); });
  form.addEventListener('change', function (e) { if (e.target !== all) sync(); });
  sync();
})();
