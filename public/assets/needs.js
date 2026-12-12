// Basket for the need form: pick from quick search, quantity per line (required or optional by mode), remove.
(function () {
  var form = document.querySelector('.need-form'); if (!form) return;
  var list = form.querySelector('#basket'), empty = form.querySelector('.basket-empty'), input = form.querySelector('#quick-q');
  var i = 0, have = {};
  function sync() { empty.style.display = Object.keys(have).length ? 'none' : ''; }
  document.addEventListener('quick:pick', function (ev) {
    var d = ev.detail; if (have[d.id]) { have[d.id].querySelector('input[name$="[quantity]"]').focus(); input.value = ''; document.querySelector('.quick-results').textContent = ''; return; }
    var n = i++, li = document.createElement('li'); li.className = 'basket-line';
    var pic = document.createElement('span'); pic.className = 'quick-pic'; if (d.thumb) { var im = document.createElement('img'); im.src = d.thumb; im.alt = ''; im.width = 40; im.height = 40; pic.appendChild(im); }
    var name = document.createElement('strong'); name.textContent = d.name;
    var pid = document.createElement('input'); pid.type = 'hidden'; pid.name = 'lines[' + n + '][product_id]'; pid.value = d.id;
    var q = document.createElement('input'); q.type = 'text'; q.inputMode = 'decimal'; q.name = 'lines[' + n + '][quantity]'; q.size = 5; q.setAttribute('aria-label', list.dataset.qtyLabel); q.placeholder = list.dataset.qtyPh || ''; if (list.dataset.required === '1') q.required = true;
    var rm = document.createElement('button'); rm.type = 'button'; rm.className = 'btn secondary'; rm.textContent = list.dataset.remove;
    rm.addEventListener('click', function () { delete have[d.id]; li.remove(); sync(); });
    li.appendChild(pic); li.appendChild(name); li.appendChild(pid); li.appendChild(q); var u = document.createElement('span'); u.className = 'basket-unit'; u.textContent = d.unit || ''; li.appendChild(u); li.appendChild(rm); list.appendChild(li); have[d.id] = li; sync();
    input.value = ''; document.querySelector('.quick-results').textContent = ''; (list.dataset.required === '1' ? q : input).focus();
  });
  form.addEventListener('submit', function (ev) { if (!Object.keys(have).length) { ev.preventDefault(); input.focus(); } });
  sync();
})();
