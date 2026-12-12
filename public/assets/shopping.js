// Shopping list: ticks are remembered in this browser only (they do not change anything in the system), print, share, copy as text.
(function () {
  var root = document.querySelector('[data-lists]'); if (!root) return;
  var boxes = root.querySelectorAll('input[type=checkbox][data-key]');
  function store(k, v) { try { if (v) localStorage.setItem('orba.shop.' + k, '1'); else localStorage.removeItem('orba.shop.' + k); } catch (e) {} }
  function stored(k) { try { return localStorage.getItem('orba.shop.' + k) === '1'; } catch (e) { return false; } }
  boxes.forEach(function (b) {
    b.checked = stored(b.dataset.key); b.closest('li').classList.toggle('done', b.checked);
    b.addEventListener('change', function () { store(b.dataset.key, b.checked); b.closest('li').classList.toggle('done', b.checked); });
  });
  function text() {
    var out = [root.dataset.heading + ' ' + new Date().toLocaleDateString('sr-Latn-RS')];
    root.querySelectorAll('.shop-group').forEach(function (g) {
      var lines = [];
      g.querySelectorAll('input[data-key]').forEach(function (b) { if (!b.checked) lines.push('\u2610 ' + b.dataset.text); });
      if (lines.length) { out.push('', g.dataset.supplier); out = out.concat(lines); }
    });
    return out.join('\n');
  }
  var pr = document.querySelector('[data-print]'); if (pr) pr.addEventListener('click', function () { window.print(); });
  var sh = document.querySelector('[data-share]');
  if (sh && navigator.share) { sh.hidden = false; sh.addEventListener('click', function () { navigator.share({ title: root.dataset.heading, text: text() }).catch(function () {}); }); }
  var cp = document.querySelector('[data-copy]'), ok = document.querySelector('[data-copied]');
  if (cp) cp.addEventListener('click', function () {
    var t = text(), done = function () { if (ok) { ok.hidden = false; setTimeout(function () { ok.hidden = true; }, 2500); } };
    if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(t).then(done, function () {});
    else { var ta = document.createElement('textarea'); ta.value = t; document.body.appendChild(ta); ta.select(); try { document.execCommand('copy'); done(); } catch (e) {} ta.remove(); }
  });
})();
