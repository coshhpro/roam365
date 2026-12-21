(function () {
  var norm = function (v) { return (v || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/\s+/g, ' ').trim(); };
  // Match at the start of the name or of any word in it (or an alias like "Dubai", "Tenerife").
  var hit = function (q, name, alias) {
    if (!q) return 0;
    if (name === q) return 4;
    if (name.indexOf(q) === 0) return 3;
    if ((' ' + name).indexOf(' ' + q) !== -1) return 2;
    if (alias && (' ' + alias).indexOf(' ' + q) !== -1) return 2;
    return 0;
  };

  // Destinations page: countries first, plus only the regional plans that cover them
  var filter = document.querySelector('[data-filter]');
  if (filter) {
    var rows = Array.prototype.slice.call(document.querySelectorAll('.dest-row'));
    var empty = document.querySelector('[data-empty]');
    var rTitle = document.querySelector('[data-region-title]');
    var apply = function () {
      var q = norm(filter.value);
      var shown = 0, codes = {};
      rows.forEach(function (r) {
        if (r.dataset.codes.indexOf(',') !== -1) return;
        var ok = !q || hit(q, r.dataset.name) > 0 || (q.length === 2 && r.dataset.codes === q);
        r.hidden = !ok;
        if (ok) { shown++; if (q) codes[r.dataset.codes] = 1; }
      });
      var anyCountry = Object.keys(codes).length;
      rows.forEach(function (r) {
        if (r.dataset.codes.indexOf(',') === -1) return;
        var list = r.dataset.codes.split(',');
        var ok = !q || hit(q, r.dataset.name) > 0 || (anyCountry && anyCountry <= 3 && list.some(function (c) { return codes[c]; }));
        r.hidden = !ok;
        if (ok) shown++;
      });
      if (rTitle) rTitle.textContent = q && anyCountry ? 'Also covered by these regional plans' : 'Regional plans';
      document.querySelectorAll('[data-group-list]').forEach(function (list) {
        var any = Array.prototype.some.call(list.children, function (c) { return !c.hidden; });
        list.hidden = !any;
        var h = list.previousElementSibling;
        if (h && h.hasAttribute('data-group')) h.hidden = !any;
      });
      if (empty) empty.hidden = shown > 0;
    };
    filter.addEventListener('input', apply);
    apply();
    filter.addEventListener('keydown', function (e) {
      if (e.key !== 'Enter') return;
      var vis = rows.filter(function (r) { return !r.hidden; });
      if (vis.length) { e.preventDefault(); location.href = vis[0].href; }
    });
  }

  // Homepage search: instant suggestions, Enter goes straight to the country
  var sform = document.querySelector('[data-search]');
  var idxEl = document.getElementById('search-index');
  if (sform && idxEl) {
    var idx = JSON.parse(idxEl.textContent);
    idx.forEach(function (d) { d.nn = norm(d.n); d.aa = norm(d.a); });
    var input = sform.querySelector('input[name=q]');
    var box = sform.querySelector('[data-suggest]');
    var results = [], active = 0;
    var draw = function () {
      var q = norm(input.value);
      results = [];
      if (q.length >= 2 || (q.length === 1)) {
        var scored = [];
        idx.forEach(function (d) {
          var s = hit(q, d.nn, d.aa);
          if (!s && q.length === 2 && !d.r && d.c === q) s = 3;
          if (s) scored.push({ d: d, s: s - d.r * 0.5 });
        });
        scored.sort(function (a, b) { return b.s - a.s || a.d.n.localeCompare(b.d.n); });
        var countries = scored.filter(function (x) { return !x.d.r; }).slice(0, 5).map(function (x) { return x.d; });
        // Add the regional plans that cover the top country (e.g. Europe for Spain)
        var regions = scored.filter(function (x) { return x.d.r; }).map(function (x) { return x.d; });
        if (countries[0]) {
          var code = countries[0].c;
          idx.forEach(function (d) { if (d.r && d.c.split(',').indexOf(code) !== -1 && regions.indexOf(d) === -1) regions.push(d); });
        }
        results = countries.concat(regions.slice(0, 2));
      }
      active = 0;
      box.innerHTML = results.map(function (d, i) {
        return '<li role="option" data-i="' + i + '"' + (i === 0 ? ' class="on"' : '') + '><img src="' + d.f + '" alt=""><span>' + d.n.replace(/</g, '&lt;') + '</span>' + (d.r ? '<em>Regional plan</em>' : '') + '</li>';
      }).join('');
      box.hidden = !results.length;
    };
    var go = function (i) { if (results[i]) location.href = '/esim/' + results[i].s; };
    input.addEventListener('input', draw);
    input.addEventListener('focus', draw);
    input.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        if (!results.length) return;
        active = (active + (e.key === 'ArrowDown' ? 1 : results.length - 1)) % results.length;
        Array.prototype.forEach.call(box.children, function (li, i) { li.classList.toggle('on', i === active); });
      } else if (e.key === 'Escape') { box.hidden = true; }
    });
    sform.addEventListener('submit', function (e) { if (results.length) { e.preventDefault(); go(active); } });
    box.addEventListener('mousedown', function (e) { var li = e.target.closest('li'); if (li) { e.preventDefault(); go(+li.dataset.i); } });
    document.addEventListener('click', function (e) { if (!sform.contains(e.target)) box.hidden = true; });
  }

  // Location page: Data / Unlimited tabs
  var ptabs = document.querySelectorAll('[data-plan-tab]');
  ptabs.forEach(function (t) {
    t.addEventListener('click', function () {
      ptabs.forEach(function (x) { x.classList.toggle('is-on', x === t); x.setAttribute('aria-selected', x === t ? 'true' : 'false'); });
      document.querySelectorAll('[data-plan-pane]').forEach(function (p) { p.hidden = p.dataset.planPane !== t.dataset.planTab; });
      var pane = document.querySelector('[data-plan-pane="' + t.dataset.planTab + '"]');
      var pick = pane.querySelector('input[data-default]') || pane.querySelector('input[checked]') || pane.querySelector('input');
      if (pick) { pick.checked = true; pick.dispatchEvent(new Event('change', { bubbles: true })); }
    });
  });
  if (location.hash === '#unlimited') { var ut = document.querySelector('[data-plan-tab="unl"]'); if (ut) ut.click(); }

  // Buy button shows the selected price
  var buy = document.querySelector('[data-buy]');
  if (buy) {
    var total = buy.querySelector('[data-total]');
    buy.addEventListener('change', function (e) {
      if (e.target.name === 'plan' && total) total.textContent = e.target.dataset.price;
    });
    buy.addEventListener('submit', function () {
      var b = buy.querySelector('button[type=submit]');
      if (b) { b.disabled = true; b.textContent = 'Taking you to secure checkout…'; }
    });
  }

  // Order page: poll until the eSIM is ready
  var poll = document.querySelector('[data-poll]');
  if (poll) {
    var tries = 0;
    var tick = function () {
      fetch(poll.dataset.poll, { cache: 'no-store' }).then(function (r) { return r.json(); }).then(function (d) {
        if (d.ready || d.status === 'failed' || (poll.dataset.status === 'pending_payment' && d.status !== 'pending_payment')) { location.reload(); return; }
        if (++tries < 90) setTimeout(tick, 2000);
      }).catch(function () { if (++tries < 60) setTimeout(tick, 5000); });
    };
    setTimeout(tick, 1200);
  }

  // Install tabs
  document.querySelectorAll('[data-tabs]').forEach(function (tabs) {
    tabs.addEventListener('click', function (e) {
      var t = e.target.closest('[data-tab]');
      if (!t) return;
      tabs.querySelectorAll('[data-tab]').forEach(function (x) { x.classList.toggle('is-on', x === t); });
      document.querySelectorAll('[data-panel]').forEach(function (p) { p.hidden = p.dataset.panel !== t.dataset.tab; });
    });
  });
  // Default to Android tab on Android phones
  if (/Android/i.test(navigator.userAgent)) {
    var a = document.querySelector('[data-tab="android"]');
    if (a) a.click();
  }

  // Copy buttons
  document.querySelectorAll('[data-copy]').forEach(function (b) {
    b.addEventListener('click', function () {
      var el = document.querySelector(b.dataset.copy);
      if (!el) return;
      (navigator.clipboard ? navigator.clipboard.writeText(el.value) : Promise.reject()).catch(function () { el.select(); document.execCommand('copy'); });
      b.textContent = 'Copied';
      setTimeout(function () { b.textContent = 'Copy'; }, 2000);
    });
  });
})();
