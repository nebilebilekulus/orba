// "⋯" buttons open the rarely used actions of one line (without JavaScript the actions are simply always visible);
// forms marked data-confirm ask first (cancelling cannot be undone).
(function () {
  document.querySelectorAll('.more-btn').forEach(function (b) {
    var p = document.getElementById(b.dataset.more); if (!p) return;
    p.hidden = true;
    b.addEventListener('click', function () { p.hidden = !p.hidden; b.setAttribute('aria-expanded', String(!p.hidden)); });
  });
  document.querySelectorAll('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (e) { if (!window.confirm(f.dataset.confirm)) e.preventDefault(); });
  });
})();
