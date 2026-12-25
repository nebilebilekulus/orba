// Order worklist: (1) a quantity above the usual one for the product (data-expected) shows a text warning, nothing is blocked;
// (2) Enter inside a quantity field never submits an order by accident.
(function () {
  document.querySelectorAll('input[data-expected]').forEach(function (inp) {
    var m = parseFloat(inp.dataset.expected); if (isNaN(m)) return;
    var w = inp.closest('.oline-main').querySelector('.order-warn');
    function check() { var n = parseFloat(String(inp.value).replace(',', '.')); if (w) w.hidden = !(n > m); }
    inp.addEventListener('input', check); check();
  });
  document.querySelectorAll('.oline-qty input[name^="qty"]').forEach(function (i) {
    i.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
  });
})();
