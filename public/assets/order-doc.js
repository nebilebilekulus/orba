// Purchase order page: print, share and copy the order text (the text itself is rendered by the server).
(function () {
  var box = document.querySelector('[data-text]'); if (!box) return;
  var text = box.textContent;
  var pr = document.querySelector('[data-print]'); if (pr) pr.addEventListener('click', function () { window.print(); });
  var sh = document.querySelector('[data-share]');
  if (sh && navigator.share) { sh.hidden = false; sh.addEventListener('click', function () { navigator.share({ title: document.querySelector('[data-order]').dataset.heading, text: text }).catch(function () {}); }); }
  var cp = document.querySelector('[data-copy]'), ok = document.querySelector('[data-copied]');
  if (cp) cp.addEventListener('click', function () {
    var done = function () { if (ok) { ok.hidden = false; setTimeout(function () { ok.hidden = true; }, 2500); } };
    if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(text).then(done, function () {});
    else { var ta = document.createElement('textarea'); ta.value = text; document.body.appendChild(ta); ta.select(); try { document.execCommand('copy'); done(); } catch (e) {} ta.remove(); }
  });
})();
