/* Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later. Dispatch "route finished" popup on every wp-admin page. */
(function () {
  'use strict';
  var C = window.MdrvAlerts, K = window.MdrvLiveCore; if (!C || !K) return;
  var box = document.createElement('div'), seen = {}, closing = {}, doneSeq = {}, seq = 0, ctx = null, timer = null;
  box.id = 'mdrv-alerts'; box.setAttribute('aria-live', 'polite'); document.body.appendChild(box);
  function load(k) { try { return JSON.parse(sessionStorage.getItem(k) || '[]') || []; } catch (e) { return []; } }
  function save(k, set) { try { sessionStorage.setItem(k, JSON.stringify(Object.keys(set).slice(-50))); } catch (e) {} }
  load('mdrvAlertsSeen').forEach(function (k) { seen[k] = 1; });
  load('mdrvAlertsClosing').forEach(function (k) { closing[k] = 1; });
  var api = K.makeApi({ root: C.root, nonce: C.nonce, ajax: C.ajax, fetch: function (u, o) { return fetch(u, o); }, onDead: function () { if (timer) clearInterval(timer); timer = null; } });
  // A short chime. Browsers may block audio until the page has been touched: that is silent, never an error.
  function chime() {
    try {
      var A = window.AudioContext || window.webkitAudioContext; if (!A) return; ctx = ctx || new A();
      var go = function () { var o = ctx.createOscillator(), g = ctx.createGain(); o.type = 'sine'; o.frequency.value = 880; g.gain.setValueAtTime(0.0001, ctx.currentTime); g.gain.exponentialRampToValueAtTime(0.2, ctx.currentTime + 0.02); g.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + 0.5); o.connect(g); g.connect(ctx.destination); o.start(); o.stop(ctx.currentTime + 0.5); };
      if (ctx.state === 'suspended' && ctx.resume) { ctx.resume().then(go, function () {}); } else { go(); }
    } catch (e) {}
  }
  // Closing: the key goes into a local set at once (render skips it, a poll already in flight cannot bring it back), the POST is retried with
  // backoff until it works, and the key leaves the set only after that. The set lives in sessionStorage so a reload does not flash it back.
  function closeKey(key, n) {
    if (!closing[key] || api.isDead()) return;
    api.call('POST', 'dispatch/alerts/close', { key: key }).then(function () { doneSeq[key] = seq; delete closing[key]; save('mdrvAlertsClosing', closing); }, function (e) { // doneSeq: a poll that started before this success may still carry the key
      if (e && e.dead) return;
      setTimeout(function () { closeKey(key, n + 1); }, Math.min(60000, 1000 * Math.pow(2, n)));
    });
  }
  function node(a) {
    var n = document.createElement('div'), t = document.createElement('span'), x = document.createElement('button');
    n.className = 'mdrv-alert'; n.setAttribute('data-key', a.key); t.textContent = a.text;
    x.type = 'button'; x.className = 'mdrv-alert-x'; x.setAttribute('aria-label', 'Close'); x.textContent = '×';
    x.onclick = function () { closing[a.key] = 1; save('mdrvAlertsClosing', closing); n.parentNode && n.parentNode.removeChild(n); closeKey(a.key, 0); };
    n.appendChild(t); n.appendChild(x); return n;
  }
  function render(alerts, my) {
    var gone = false, live = {}, shown = alerts.filter(function (a) { return !closing[a.key] && !(doneSeq[a.key] >= my); });
    Object.keys(doneSeq).forEach(function (k) { if (doneSeq[k] < my) delete doneSeq[k]; });
    Object.keys(closing).forEach(function (k) { if (!alerts.some(function (a) { return a.key === k; })) { delete closing[k]; gone = true; } }); // the server no longer lists it: closed (or expired)
    if (gone) save('mdrvAlertsClosing', closing);
    var fresh = K.newKeys(seen, shown);
    shown.forEach(function (a) { live[a.key] = 1; if (!box.querySelector('[data-key="' + a.key + '"]')) box.appendChild(node(a)); });
    [].slice.call(box.children).forEach(function (n) { if (!live[n.getAttribute('data-key')]) box.removeChild(n); });
    if (fresh.length) { fresh.forEach(function (k) { seen[k] = 1; }); save('mdrvAlertsSeen', seen); chime(); }
  }
  function poll() { if (document.hidden || api.isDead()) return; var my = ++seq; api.call('GET', 'dispatch/alerts').then(function (j) { render(j.alerts || [], my); }, function () {}); }
  document.addEventListener('visibilitychange', poll);
  Object.keys(closing).forEach(function (k) { closeKey(k, 0); }); // resume closes left from before a reload
  poll(); timer = setInterval(poll, (C.poll || 20) * 1000);
})();
