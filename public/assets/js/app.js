(function () {
  // Destination filter
  var filter = document.querySelector('[data-filter]');
  if (filter) {
    var rows = Array.prototype.slice.call(document.querySelectorAll('.dest-row'));
    var empty = document.querySelector('[data-empty]');
    var apply = function () {
      var q = filter.value.trim().toLowerCase();
      var shown = 0;
      rows.forEach(function (r) {
        var hit = !q || r.dataset.name.indexOf(q) !== -1;
        r.hidden = !hit;
        if (hit) shown++;
      });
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
    // Enter jumps straight to a single match
    filter.addEventListener('keydown', function (e) {
      if (e.key !== 'Enter') return;
      var vis = rows.filter(function (r) { return !r.hidden; });
      if (vis.length) { e.preventDefault(); location.href = vis[0].href; }
    });
  }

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
        if (d.ready || d.status === 'failed') { location.reload(); return; }
        if (++tries < 60) setTimeout(tick, 3000);
      }).catch(function () { if (++tries < 60) setTimeout(tick, 5000); });
    };
    setTimeout(tick, 2500);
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
