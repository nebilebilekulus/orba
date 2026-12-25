// Receiving: a quantity that differs from what is still owed opens the note of that line (a note is then mandatory);
// panels that carry entries (after a rejected submit) or expiry rows start open; a card opens when its address is in the URL;
// ticking "close the remainder" asks first.
(function () {
  function open(id) { var p = document.getElementById(id); if (!p) return; p.hidden = false; var b = document.querySelector('[data-more="' + id + '"]'); if (b) b.setAttribute('aria-expanded', 'true'); }
  document.querySelectorAll('.more-btn[data-open]').forEach(function (b) { open(b.dataset.more); });
  document.querySelectorAll('input[data-remaining]').forEach(function (i) {
    i.addEventListener('input', function () {
      var v = parseFloat(String(i.value).replace(',', '.')), r = parseFloat(i.dataset.remaining);
      if (!isNaN(v) && Math.abs(v - r) > 0.00005) open(i.dataset.panel);
    });
    i.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
  });
  if (location.hash.indexOf('#o-') === 0) { var c = document.getElementById(location.hash.slice(1)); if (c && c.tagName === 'DETAILS') c.open = true; }
  document.querySelectorAll('input[data-confirm-check]').forEach(function (cb) {
    cb.addEventListener('change', function () { if (cb.checked && !window.confirm(cb.dataset.confirmCheck)) cb.checked = false; });
  });
})();
