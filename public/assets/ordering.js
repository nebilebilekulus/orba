// Order form: a quantity above the usual one for the product (data-expected) shows a text warning; nothing is blocked.
(function () {
  document.querySelectorAll('input[data-expected]').forEach(function (inp) {
    var m = parseFloat(inp.dataset.expected); if (isNaN(m)) return;
    var w = inp.parentNode.querySelector('.order-warn');
    function check() { var n = parseFloat(String(inp.value).replace(',', '.')); if (w) w.hidden = !(n > m); }
    inp.addEventListener('input', check); check();
  });
})();
