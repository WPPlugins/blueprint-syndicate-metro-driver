/* Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later. Pure helpers for the dispatch Live map and the finished-route popup (no DOM, no network). Tested with node: tests/js/live-core.test.js */
(function (root, factory) {
  var api = factory();
  if (typeof module === 'object' && module.exports) module.exports = api; else root.MdrvLiveCore = api;
})(this, function () {
  'use strict';
  var PALETTE = ['#1d4ed8', '#c2410c', '#7c3aed', '#0f766e', '#be185d', '#4d7c0f', '#b45309', '#0369a1'];
  /** One colour per driver, the same in the list and on the map. */
  function routeColor(id) { return PALETTE[Math.abs(parseInt(id, 10) || 0) % PALETTE.length]; }
  function ageText(s) { return s == null ? 'no ping' : (s < 90 ? s + ' s ago' : Math.round(s / 60) + ' min ago'); }
  /** Time of day as g:ia ("9:02am") in the SITE timezone (an IANA name sent by the server); a bad name falls back to the browser zone. One format for the whole page. */
  function makeFmt(tz) {
    return function (ms) {
      var o = { hour: 'numeric', minute: '2-digit' };
      var run = function (z) { if (z) o.timeZone = z; return new Date(ms).toLocaleTimeString('en-US', o).replace(/\s+/g, '').toLowerCase(); };
      try { return run(tz); } catch (e) { delete o.timeZone; return run(''); }
    };
  }
  /** The driver's last-ping line: parts that are null, undefined, empty or the word "null" are left out. */
  function fixLine(f, unit) { // unit: the store's distance unit ('mi' = feet, else metres)
    var ok = function (v) { return v !== null && v !== undefined && v !== '' && v !== 'null' && v !== 'undefined'; }, p = ['Last ping ' + ageText(f.age_s)];
    if (ok(f.accuracy)) p.push('+/-' + (unit === 'mi' ? Math.round(f.accuracy * 3.28084) + ' ft' : Math.round(f.accuracy) + ' m'));
    if (ok(f.battery)) p.push('battery ' + f.battery + '%' + (f.charging ? ' (charging)' : ''));
    if (ok(f.source)) p.push(f.source);
    return p.join(', ');
  }
  /**
   * Way back after a finished route. The SERVER decides every state (returning, late, at_office, off); this only animates the
   * countdown from the stored expected time. serverNowMs = browser clock corrected by the server's clock. Times are the server's own g:ia text.
   */
  function backState(back, serverNowMs) {
    if (!back) return null;
    if (back.status === 'at_office') return { kind: 'at_office', text: 'Back at office', red: false };
    if (back.status === 'off') return { kind: 'off', text: 'Clocked out (off route)', red: false };
    if (!back.expected_ts) return { kind: 'returning', text: 'Heading back to the office', red: false };
    var over = serverNowMs - back.expected_ts * 1000, at = back.expected_text || '';
    if (back.status === 'late') return { kind: 'late', text: Math.max(back.late_back_min || 0, Math.floor(over / 60000)) + ' min late (was due ' + at + ')', red: true };
    if (over > 0) return { kind: 'returning', text: 'Back about ' + at + ' (' + Math.max(1, Math.floor(over / 60000)) + ' min over)', red: false };
    return { kind: 'returning', text: 'Back about ' + at + ' (in ' + Math.max(1, Math.ceil(-over / 60000)) + ' min)', red: false };
  }
  /**
   * REST client with the WordPress cookie nonce. A stale nonce (403 rest_cookie_invalid_nonce, long-open tabs) is refreshed once from
   * admin-ajax rest-nonce and the call retried; 401, any other 403 or a failed refresh stops everything (onDead).
   */
  function makeApi(o) {
    var st = { nonce: o.nonce, dead: false }, f = o.fetch || (typeof fetch === 'function' ? fetch : null);
    function die() { st.dead = true; if (o.onDead) o.onDead(); return Promise.reject({ dead: true }); }
    function send(method, path, body) {
      var opt = { method: method, credentials: 'same-origin', headers: { 'X-WP-Nonce': st.nonce, 'Accept': 'application/json' } };
      if (body !== undefined) { opt.headers['Content-Type'] = 'application/json'; opt.body = JSON.stringify(body); }
      return f(o.root + path, opt).then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { status: r.status, ok: r.ok, json: j }; }); });
    }
    function refresh() {
      return f(o.ajax + (o.ajax.indexOf('?') < 0 ? '?' : '&') + 'action=rest-nonce', { credentials: 'same-origin' }).then(function (r) { if (!r.ok) throw new Error('nonce'); return r.text(); })
        .then(function (t) { t = String(t).trim(); if (!/^[A-Za-z0-9]{6,}$/.test(t)) throw new Error('nonce'); st.nonce = t; });
    }
    function call(method, path, body, retried) {
      if (st.dead) return Promise.reject({ dead: true });
      return send(method, path, body).then(function (x) {
        if (x.ok) return x.json;
        if (x.status === 401) return die();
        if (x.status === 403) {
          if (x.json && x.json.code === 'rest_cookie_invalid_nonce' && !retried) return refresh().then(function () { return call(method, path, body, true); }, function () { return die(); });
          return die();
        }
        throw { status: x.status };
      });
    }
    return { call: call, isDead: function () { return st.dead; }, nonce: function () { return st.nonce; } };
  }
  /** Straight polyline through the stops in their current order (stops without a point are skipped). */
  function routePath(stops) {
    return (stops || []).filter(function (s) { return s.lat != null && s.lng != null; }).map(function (s) { return { lat: +s.lat, lng: +s.lng }; });
  }
  /** Google encoded polyline to lat/lng points. */
  function decodePolyline(s) {
    var out = [], i = 0, lat = 0, lng = 0;
    function next() { var r = 0, sh = 0, b; do { b = s.charCodeAt(i++) - 63; r |= (b & 31) << sh; sh += 5; } while (b >= 32); return r & 1 ? ~(r >> 1) : r >> 1; }
    while (i < (s || '').length) { lat += next(); lng += next(); out.push({ lat: lat / 1e5, lng: lng / 1e5 }); }
    return out;
  }
  /** Alert keys not shown before (drives the chime). */
  function newKeys(seen, alerts) { return (alerts || []).map(function (a) { return a.key; }).filter(function (k) { return !seen[k]; }); }
  return { decodePolyline: decodePolyline, PALETTE: PALETTE, routeColor: routeColor, ageText: ageText, backState: backState, makeFmt: makeFmt, fixLine: fixLine, makeApi: makeApi, routePath: routePath, newKeys: newKeys };
});
