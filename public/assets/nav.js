// Mobile navigation: the menu is a drawer opened from the top bar; without JavaScript it stays a plain list.
(function () {
  var b = document.querySelector('.burger'), m = document.getElementById('menu'), s = document.querySelector('.scrim');
  if (!b || !m) return;
  function set(open) {
    m.classList.toggle('open', open); b.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (s) s.hidden = !open; document.body.classList.toggle('menu-open', open);
    if (open) { var a = m.querySelector('a'); if (a) a.focus(); } else { b.focus(); }
  }
  b.addEventListener('click', function () { set(!m.classList.contains('open')); });
  if (s) s.addEventListener('click', function () { set(false); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && m.classList.contains('open')) set(false); });
  m.addEventListener('click', function (e) { if (e.target.closest && e.target.closest('a') && window.innerWidth < 900) set(false); });
})();
