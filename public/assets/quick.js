// Quick product search (R-04): results from 2 characters, thumbnails, one tap to pick.
(function () {
  var box = document.querySelector('.quick');
  if (!box) return;
  var input = box.querySelector('input'), list = box.querySelector('.quick-results');
  var min = parseInt(box.dataset.min, 10) || 2, timer = null, seq = 0;
  function render(items) {
    list.textContent = '';
    if (!items.length) { var li = document.createElement('li'); li.className = 'quick-empty'; li.textContent = box.dataset.empty; list.appendChild(li); return; }
    items.forEach(function (it) {
      var li = document.createElement('li'); li.setAttribute('role', 'option'); li.tabIndex = 0; li.dataset.id = it.id; li.dataset.thumb = it.thumb || ''; li.dataset.expLow = it.exp_low == null ? '' : it.exp_low; li.dataset.expOut = it.exp_out == null ? '' : it.exp_out; li.dataset.expAny = it.exp_any == null ? '' : it.exp_any; li.dataset.unit = it.unit || '';
      var pic = document.createElement('span'); pic.className = 'quick-pic';
      if (it.thumb) { var img = document.createElement('img'); img.src = it.thumb; img.alt = ''; img.width = 40; img.height = 40; img.loading = 'lazy'; pic.appendChild(img); }
      var txt = document.createElement('span'); txt.className = 'quick-txt';
      var n = document.createElement('strong'); n.textContent = it.name; txt.appendChild(n);
      var s = document.createElement('small'); s.textContent = (it.source ? it.source + ' · ' : '') + it.unit; txt.appendChild(s);
      li.appendChild(pic); li.appendChild(txt); list.appendChild(li);
    });
  }
  function run() {
    var q = input.value.trim();
    if (q.length < min) { list.textContent = ''; return; }
    var mine = ++seq;
    fetch(box.dataset.endpoint + '?q=' + encodeURIComponent(q), { credentials: 'same-origin' })
      .then(function (r) { return r.ok ? r.json() : { results: [] }; })
      .then(function (d) { if (mine === seq) render(d.results || []); })
      .catch(function () {});
  }
  input.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(run, 120); });
  list.addEventListener('click', function (ev) {
    var li = ev.target.closest('li[data-id]'); if (!li) return;
    document.dispatchEvent(new CustomEvent('quick:pick', { detail: { id: li.dataset.id, name: li.querySelector('strong').textContent, thumb: li.dataset.thumb, unit: li.dataset.unit, expLow: li.dataset.expLow, expOut: li.dataset.expOut, expAny: li.dataset.expAny } }));
  });
})();
